<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_confluencebridge\local;

use local_confluencebridge\api\api_exception;
use local_confluencebridge\api\client;

/**
 * Brings one course and its Confluence side in line: space, page and permissions.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_manager {
    /** @var int Per run, ask Confluence about at most this many unknown users. */
    private const MAX_LOOKUPS = 200;

    /** @var int Seconds until the rest follows after an outage. */
    private const RETRY = 15 * MINSECS;

    /** @var client API client. */
    private client $client;
    /** @var \stdClass Site row. */
    private \stdClass $site;
    /** @var array Rule that applies. */
    private array $rule;
    /** @var \stdClass Course row. */
    private \stdClass $course;
    /** @var bool When true nothing is written to Confluence. */
    private bool $dryrun;
    /** @var string[] Messages collected during the run. */
    private array $messages = [];
    /** @var string Worst status seen so far. */
    private string $status = logger::OK;
    /** @var int Accounts of people up to this id were looked up in an earlier run. */
    private int $lookupafter = 0;
    /** @var int People whose account is looked up in the next run. */
    private int $waiting = 0;
    /** @var array People about whose account nothing is known yet, id => true. They keep what they have. */
    private array $undecided = [];
    /** @var bool Whether the groups of the rule could not be read. */
    private bool $groupsunknown = false;
    /** @var bool Whether the permissions were compared in this run. */
    private bool $compared = false;
    /** @var int[]|null When the rest has to follow in another run: "delay" in seconds, and "after" for the lookups. */
    private ?array $again = null;

    /**
     * Constructor.
     *
     * @param client $client API client for the rule's site.
     * @param \stdClass $site Site row.
     * @param array $rule Rule (as returned by rule_repository).
     * @param \stdClass $course Course row.
     * @param bool $dryrun Do not change anything in Confluence.
     */
    public function __construct(client $client, \stdClass $site, array $rule, \stdClass $course, bool $dryrun = false) {
        $this->client = $client;
        $this->site = $site;
        $this->rule = $rule;
        $this->course = $course;
        $this->dryrun = $dryrun;
    }

    /**
     * Sync one course by id. Finds the rule and the site itself and never throws.
     *
     * @param int $courseid Course id.
     * @param int|null $userid User who asked for it, for the log.
     * @param int $lookupafter Look up accounts only of people after this user id, the others were tried before.
     * @return array With status and messages, and "again" with "delay" and "after" when another run has to follow.
     */
    public static function run(int $courseid, ?int $userid = null, int $lookupafter = 0): array {
        global $DB;
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course) {
            return ['status' => logger::ERROR, 'messages' => [get_string('sync_nocourse', 'local_confluencebridge')]];
        }
        $rule = rule_repository::for_course($course);
        if (!$rule) {
            $messages = [get_string('sync_norule', 'local_confluencebridge')];
            $dryrun = (bool) get_config('local_confluencebridge', 'dryrun');
            if ($message = self::take_back($dryrun, $courseid)) {
                $messages[] = $message;
                logger::log('sync', $dryrun ? logger::DRYRUN : logger::OK, implode(' | ', $messages), $courseid, null, $userid);
            }
            return ['status' => 'skipped', 'messages' => $messages];
        }
        $site = site_repository::get((int) $rule['siteid']);
        if (!$site->enabled) {
            return ['status' => 'skipped', 'messages' => [get_string('sync_siteoff', 'local_confluencebridge', $site->name)]];
        }
        $manager = null;
        try {
            $manager = new self(
                site_repository::client_for($site),
                $site,
                $rule,
                $course,
                (bool) get_config('local_confluencebridge', 'dryrun')
            );
            $manager->lookupafter = $lookupafter;
            return $manager->execute($userid);
        } catch (\Throwable $e) {
            $message = $e instanceof api_exception ? $e->getMessage() . ' ' . ($e->debuginfo ?? '') : $e->getMessage();
            logger::log('sync', logger::ERROR, trim($message), (int) $course->id, (int) $site->id, $userid);
            self::remember_status((int) $course->id, (int) $site->id, 'error', trim($message));
            // The search for accounts goes on in another run, whatever failed in this one.
            $again = $manager?->again;
            if ($e instanceof api_exception && $e->status === 429) {
                $again = ['delay' => max($e->wait(), $again['delay'] ?? 0), 'after' => $again['after'] ?? $lookupafter];
            } else if (!$again && $lookupafter && !$manager?->compared && ($e->status ?? 0) !== 401) {
                $again = ['delay' => self::RETRY, 'after' => $lookupafter];
            }
            return ['status' => logger::ERROR, 'messages' => [trim($message)], 'again' => $again];
        }
    }

    /**
     * Do the work.
     *
     * @param int|null $userid User who asked for it.
     * @return array With status and messages.
     * @throws api_exception When Confluence refuses something essential.
     */
    public function execute(?int $userid = null): array {
        $vars = $this->vars();
        $managed = ($this->rule['permmode'] ?? 'none') !== 'none';
        // First of all, so that it also happens when something below fails.
        if (!$managed) {
            $this->note_taken_back(null);
        } else if (!$this->dryrun) {
            $this->note_taken_back((int) $this->site->id);
        }
        try {
            $space = $this->ensure_space($vars);
        } catch (api_exception $e) {
            $link = $this->link();
            if ($managed && $link && $link->spacekey && !in_array($e->status, [401, 429], true)) {
                // The space of the rule is not there. People who have left still lose access to the one used until now.
                try {
                    $this->sync_permissions($link, (string) $link->spacekey, $vars, true);
                } catch (api_exception $second) {
                    // The first problem says more. The nightly task tries again.
                    unset($second);
                }
            }
            throw $e;
        }
        if ($space === null) {
            return $this->finish($userid);
        }
        $spacekey = (string) $space['key'];
        $link = $this->upsert_link($spacekey, (string) $space['id']);
        try {
            $this->publish_page($link, $space, $vars);
        } finally {
            // A problem with the page must not keep people in the space who have left the course.
            $link = $this->link();
            if ($managed) {
                $this->note_taken_back((int) $this->site->id, $spacekey);
                $this->sync_permissions($link, $spacekey, $vars);
            }
        }
        $this->touch_link($link);
        return $this->finish($userid);
    }

    /**
     * Give up the permissions this course got outside of the space to keep.
     *
     * @param bool $dryrun Only count them.
     * @param int $courseid Course id.
     * @param int|null $keepsiteid Site to keep, null for none.
     * @param string|null $keepspacekey Space to keep on that site, null for all.
     * @return string|null What happened, null if there was nothing to do.
     */
    private static function take_back(bool $dryrun, int $courseid, ?int $keepsiteid = null, ?string $keepspacekey = null): ?string {
        if ($dryrun) {
            $count = grant_store::count_unwanted($courseid, $keepsiteid, $keepspacekey);
            return $count ? get_string('sync_takebackdry', 'local_confluencebridge', $count) : null;
        }
        $count = grant_store::release($courseid, $keepsiteid, $keepspacekey);
        return $count ? get_string('sync_takeback', 'local_confluencebridge', $count) : null;
    }

    /**
     * The same for this run, with a message.
     *
     * @param int|null $keepsiteid Site to keep, null for none.
     * @param string|null $keepspacekey Space to keep on that site, null for all.
     * @return void
     */
    private function note_taken_back(?int $keepsiteid, ?string $keepspacekey = null): void {
        if ($message = self::take_back($this->dryrun, (int) $this->course->id, $keepsiteid, $keepspacekey)) {
            $this->note($message, $this->dryrun ? logger::DRYRUN : logger::OK);
        }
    }

    /**
     * Placeholder values for templates.
     *
     * @return array
     */
    private function vars(): array {
        // Not in the language of the person who started the sync, or the title of the page would change with every person.
        return course_data::in_language_of($this->course, function (): array {
            $category = \core_course_category::get($this->course->category, IGNORE_MISSING, true);
            return [
                'shortname' => $this->course->shortname,
                'fullname' => course_data::name($this->course->fullname, (int) $this->course->id),
                'idnumber' => $this->course->idnumber ?? '',
                'id' => (string) $this->course->id,
                'category' => $category ? course_data::plain($category->get_formatted_name()) : '',
            ];
        });
    }

    /**
     * Note a message and raise the status if needed.
     *
     * @param string $message Message.
     * @param string $status Status the message implies.
     * @return void
     */
    private function note(string $message, string $status = logger::OK): void {
        $this->messages[] = $message;
        $order = [logger::OK => 0, logger::DRYRUN => 1, logger::WARNING => 2, logger::ERROR => 3];
        if ($order[$status] > $order[$this->status]) {
            $this->status = $status;
        }
    }

    /**
     * Log and return the outcome.
     *
     * @param int|null $userid Acting user.
     * @return array
     */
    private function finish(?int $userid): array {
        $status = $this->dryrun && $this->status === logger::OK ? logger::DRYRUN : $this->status;
        logger::log('sync', $status, implode(' | ', $this->messages), (int) $this->course->id, (int) $this->site->id, $userid);
        return ['status' => $status, 'messages' => $this->messages, 'again' => $this->again];
    }

    /**
     * Find or create the space for this course.
     *
     * @param array $vars Template values.
     * @return array|null Space data, or null when a dry run stopped before creating it.
     */
    private function ensure_space(array $vars): ?array {
        $mode = $this->rule['linkmode'];
        if ($mode === 'ownspace') {
            return $this->ensure_own_space($vars);
        }
        $key = (string) $this->rule['sharedspacekey'];
        $space = $this->client->get_space_by_key($key);
        if (!$space) {
            throw new api_exception(get_string('sync_nospace', 'local_confluencebridge', $key));
        }
        return $space;
    }

    /**
     * Find the space that was created for this course, or create it.
     *
     * Teachers can change the names the key is made of. So the space of a linked course stays the same, and a space that
     * already exists is never taken over.
     *
     * @param array $vars Template values.
     * @return array|null Space data, or null when a dry run stopped before creating it.
     * @throws api_exception When the space belongs to something else.
     */
    private function ensure_own_space(array $vars): ?array {
        $link = $this->link();
        if ($link && $link->ownspace) {
            $space = $this->client->get_space_by_key((string) $link->spacekey);
            if ($space && (string) $space['id'] === (string) $link->spaceid) {
                return $space;
            }
        }
        $key = key_generator::space_key($this->rule['spacekeytemplate'] ?: 'M{id}', $vars);
        if ($this->client->get_space_by_key($key)) {
            throw new api_exception(get_string('sync_spaceexists', 'local_confluencebridge', $key));
        }
        $name = key_generator::render_name($this->rule['spacenametemplate'] ?: '{fullname}', $vars, key_generator::MAX_NAME);
        if ($this->dryrun) {
            $message = get_string('sync_createspacedry', 'local_confluencebridge', ['key' => $key, 'name' => $name]);
            $this->note($message, logger::DRYRUN);
            return null;
        }
        try {
            $created = $this->client->create_space($key, $name, 'Created by Moodle for course ' . $this->course->shortname);
        } catch (api_exception $e) {
            // The space may be there although the answer got lost. It did not exist a moment ago, so it is ours. Later nobody
            // could tell any more, and every sync would refuse it.
            $created = $e->is_outage() ? $this->client->get_space_by_key($key) : null;
            if (!$created) {
                throw $e;
            }
        }
        // No further request before the space is recorded: if that failed, the next sync would refuse the space.
        $space = isset($created['id'], $created['key']) ? $created : $this->client->get_space_by_key($key);
        if (!$space) {
            throw new api_exception(get_string('sync_spacelost', 'local_confluencebridge', $key));
        }
        $this->note(get_string('sync_spacecreated', 'local_confluencebridge', $key));
        return $space;
    }

    /**
     * Current link row, if any.
     *
     * @return \stdClass|null
     */
    private function link(): ?\stdClass {
        global $DB;
        $row = $DB->get_record('local_confluencebridge_link', [
            'courseid' => $this->course->id, 'siteid' => $this->site->id]);
        return $row ?: null;
    }

    /**
     * Create or refresh the link row.
     *
     * @param string $spacekey Space key.
     * @param string $spaceid Space id.
     * @return \stdClass
     */
    private function upsert_link(string $spacekey, string $spaceid): \stdClass {
        global $DB;
        $now = time();
        $ownspace = $this->rule['linkmode'] === 'ownspace' ? 1 : 0;
        $link = $this->link();
        if ($link) {
            if ((string) $link->rootpageid !== '' && (string) $link->spaceid !== $spaceid) {
                // The rule leads to another space now. Otherwise the page in the old one would be updated for ever.
                $this->note(get_string('sync_pagemoved', 'local_confluencebridge', $link->spacekey));
                $link->rootpageid = $link->rooturl = $link->contenthash = null;
            }
            $link->ownspace = $ownspace;
            $link->spacekey = $spacekey;
            $link->spaceid = $spaceid;
            $link->ruleid = $this->rule['id'];
            $link->timemodified = $now;
            if (!$this->dryrun) {
                $DB->update_record('local_confluencebridge_link', $link);
            }
            return $link;
        }
        $link = (object) [
            'courseid' => $this->course->id, 'siteid' => $this->site->id, 'ruleid' => $this->rule['id'],
            'spaceid' => $spaceid, 'spacekey' => $spacekey, 'ownspace' => $ownspace, 'rootpageid' => null,
            'rooturl' => null, 'contenthash' => null, 'lastsync' => 0, 'laststatus' => 'new', 'lasterror' => null,
            'timecreated' => $now, 'timemodified' => $now,
        ];
        if (!$this->dryrun) {
            $link->id = $DB->insert_record('local_confluencebridge_link', $link);
        }
        return $link;
    }

    /**
     * The page that was written before, unless somebody deleted it in Confluence.
     *
     * @param string $pageid Page id.
     * @return array|null
     */
    private function written_page(string $pageid): ?array {
        try {
            $page = $this->client->get_page($pageid);
        } catch (api_exception $e) {
            if ($e->status === 404) {
                return null;
            }
            throw $e;
        }
        return ($page['status'] ?? 'current') === 'current' ? $page : null;
    }

    /**
     * Create or update the course page.
     *
     * @param \stdClass $link Link row.
     * @param array $space Space data.
     * @param array $vars Template values.
     * @return void
     */
    private function publish_page(\stdClass $link, array $space, array $vars): void {
        global $DB;
        $options = $this->rule['publish'] ?? [];
        if ($this->rule['linkmode'] === 'existing' || !array_filter($options)) {
            return;
        }
        if (!$this->course->visible) {
            $this->note(get_string('sync_hiddenpage', 'local_confluencebridge'));
            return;
        }
        $template = $this->rule['pagetitletemplate'] ?: '{fullname} ({shortname})';
        $title = key_generator::render_name($template, $vars, key_generator::MAX_TITLE);
        $body = content_builder::course_page(course_data::collect($this->course, $options), $options);
        $hash = content_builder::hash($title . "\n" . $body);
        $page = empty($link->rootpageid) ? null : $this->written_page((string) $link->rootpageid);
        if (!$page && !empty($link->rootpageid)) {
            $this->note(get_string('sync_pagegone', 'local_confluencebridge'));
            $link->rootpageid = null;
        }
        if ($page && $link->contenthash === $hash) {
            $this->note(get_string('sync_pagesame', 'local_confluencebridge'));
            return;
        }
        if ($this->dryrun) {
            $this->note(
                get_string(
                    empty($link->rootpageid) ? 'sync_createpagedry' : 'sync_updatepagedry',
                    'local_confluencebridge',
                    $title
                ),
                logger::DRYRUN
            );
            return;
        }
        $spaceid = (string) $space['id'];
        if ($page) {
            $version = (int) ($page['version']['number'] ?? 1);
            $this->client->update_page((string) $link->rootpageid, $title, $body, $version, 'Updated by Moodle');
            $pageid = (string) $link->rootpageid;
            $this->note(get_string('sync_pageupdated', 'local_confluencebridge', $title));
        } else {
            if ($this->client->find_page_by_title($spaceid, $title)) {
                throw new api_exception(get_string('sync_pageexists', 'local_confluencebridge', $title));
            }
            $parent = $this->rule['linkmode'] === 'sharedspace' ? (string) $this->rule['parentpageid'] : null;
            try {
                $page = $this->client->create_page($spaceid, $title, $body, $parent);
            } catch (api_exception $e) {
                // As with the space: a page whose answer got lost would be refused by every later sync.
                $page = $e->is_outage() ? $this->client->find_page_by_title($spaceid, $title) : null;
                if (!$page) {
                    throw $e;
                }
            }
            $pageid = (string) $page['id'];
            $this->note(get_string('sync_pagecreated', 'local_confluencebridge', $title));
        }
        $link->rootpageid = $pageid;
        $link->rooturl = $this->site->siteurl . '/wiki/spaces/' . $space['key'] . '/pages/' . $pageid;
        $link->contenthash = $hash;
        $DB->update_record('local_confluencebridge_link', $link);
    }

    /**
     * Mark the link as synced.
     *
     * @param \stdClass|null $link Link row.
     * @return void
     */
    private function touch_link(?\stdClass $link): void {
        global $DB;
        if ($this->dryrun || !$link || empty($link->id)) {
            return;
        }
        $DB->update_record('local_confluencebridge_link', (object) [
            'id' => $link->id, 'lastsync' => time(), 'timemodified' => time(),
            'laststatus' => $this->status === logger::OK ? 'ok' : $this->status, 'lasterror' => null,
        ]);
    }

    /**
     * Store a failure on the link, if one exists.
     *
     * @param int $courseid Course id.
     * @param int $siteid Site id.
     * @param string $status Status.
     * @param string $error Error text.
     * @return void
     */
    private static function remember_status(int $courseid, int $siteid, string $status, string $error): void {
        global $DB;
        $link = $DB->get_record('local_confluencebridge_link', ['courseid' => $courseid, 'siteid' => $siteid]);
        if ($link) {
            $DB->update_record('local_confluencebridge_link', (object) [
                'id' => $link->id, 'laststatus' => $status, 'lasterror' => \core_text::substr(fix_utf8($error), 0, 2000),
                'timemodified' => time(),
            ]);
        }
    }

    /**
     * Compute and apply the space permissions.
     *
     * @param \stdClass|null $link Link row.
     * @param string $spacekey Space key.
     * @param array $vars Template values.
     * @param bool $removeonly Only take back what people who have left no longer need.
     * @return void
     */
    private function sync_permissions(?\stdClass $link, string $spacekey, array $vars, bool $removeonly = false): void {
        global $DB;
        if (!$link || empty($link->id)) {
            $this->note(get_string('sync_permissionslater', 'local_confluencebridge'), logger::DRYRUN);
            return;
        }
        if ($this->rule['permmode'] === 'groups') {
            $desired = $removeonly ? [] : $this->desired_for_groups($vars);
            $this->groupsunknown = $this->groupsunknown || $removeonly;
        } else {
            $desired = $this->desired_for_users(!$removeonly);
        }
        $actual = $this->client->get_space_permissions($spacekey);
        $managed = array_map(fn($r) => (array) $r, $DB->get_records(grant_store::TABLE, [
            'linkid' => $link->id, 'timereleased' => 0]));
        if (!$this->course->visible) {
            $desired = $this->without_early_access($desired, $managed);
        }
        $there = array_flip(array_map([permission_planner::class, 'key'], $actual));
        $stay = array_filter($managed, fn($row) => isset($there[permission_planner::key($row)]) && $this->stays($row));
        $desired = array_merge($desired, $stay);
        $plan = permission_planner::plan($desired, $actual, $managed);
        if (!$this->dryrun) {
            // Several courses can need the same permission. It must stay until the last one gives it up.
            $given = array_intersect_key(
                grant_store::given((int) $link->siteid, $spacekey),
                array_flip(array_map([permission_planner::class, 'key'], $actual))
            );
            // What this course has already recorded needs no further query.
            $given = array_diff_key($given, array_flip(array_map([permission_planner::class, 'key'], $managed)));
            foreach ($desired as $row) {
                if (isset($given[permission_planner::key($row)])) {
                    grant_store::add($link, $row);
                }
            }
            // Records without a permission: its request got lost, or somebody removed it in Confluence. If it is given by hand
            // later, it is not ours. Requests that Confluence carries out late get their time.
            $wanted = array_flip(array_map([permission_planner::class, 'key'], $desired));
            foreach ($managed as $row) {
                $key = permission_planner::key($row);
                if (!isset($there[$key]) && !isset($wanted[$key]) && $row['timecreated'] < time() - grant_store::LATE) {
                    grant_store::forget($link, $row);
                }
            }
        }

        if ($removeonly) {
            $plan['add'] = [];
        }
        // Access ends before new access is given, so that trouble with one person does not keep another in the space.
        // Another order every time, so that lasting failures do not always stand before the same others.
        shuffle($plan['remove']);
        [$removed, $failed, $stopped] = $this->apply_all($plan['remove'], fn($row) => $this->remove($link, $row));
        $added = 0;
        if (!$stopped) {
            [$added, $notadded, $stopped] = $this->apply_all($plan['add'], fn($row) => $this->add($link, $spacekey, $row));
            $failed += $notadded;
        }
        if ($stopped) {
            $left = count($plan['add']) + count($plan['remove']) - $added - $removed;
            $this->note(get_string('sync_stopped', 'local_confluencebridge', $left), logger::WARNING);
            if ($stopped->status === 429) {
                $this->again = ['delay' => $stopped->wait(), 'after' => $this->again['after'] ?? $this->lookupafter];
            }
        }
        $this->compared = true;
        $message = get_string($this->dryrun ? 'sync_permissionsdry' : 'sync_permissions', 'local_confluencebridge', [
            'added' => $added,
            'removed' => $removed,
            'kept' => $plan['keep'],
        ]);
        if ($failed) {
            $message .= ' ' . get_string('sync_permissionsfailed', 'local_confluencebridge', $failed);
        }
        $this->note($message, $this->dryrun ? logger::DRYRUN : logger::OK);
    }

    /**
     * Whether a permission given earlier stays because it is not known yet if somebody still needs it.
     *
     * @param array $row Permission that Moodle gave for this course.
     * @return bool
     */
    private function stays(array $row): bool {
        if ($row['subjecttype'] === 'group') {
            return $this->groupsunknown;
        }
        // Only what belongs to the present role. Without an entry the person has left or has no account.
        $level = $this->undecided[(int) $row['userid']] ?? null;
        return $level !== null && in_array([$row['operation'], $row['target']], levels::operations($level), true);
    }

    /**
     * Carry out changes one after the other, until Confluence cannot be reached any more.
     *
     * @param array $rows Permissions.
     * @param callable $change Gets a permission and changes it in Confluence.
     * @return array Number of changes, number of failures, and the api_exception that stopped the work or null.
     */
    private function apply_all(array $rows, callable $change): array {
        if ($this->dryrun) {
            return [count($rows), 0, null];
        }
        $done = $failed = 0;
        $guard = new outage_guard();
        foreach ($rows as $row) {
            try {
                $change($row);
                $guard->answered();
                $done++;
            } catch (api_exception $e) {
                $failed++;
                if ($guard->stops($e)) {
                    return [$done, $failed, $e];
                }
            }
        }
        return [$done, $failed, null];
    }

    /**
     * Take back a permission.
     *
     * @param \stdClass $link Link row.
     * @param array $row Permission as Confluence lists it.
     * @return void
     * @throws api_exception
     */
    private function remove(\stdClass $link, array $row): void {
        try {
            grant_store::remove($this->client, $link, $row);
        } catch (api_exception $e) {
            $this->note(get_string('sync_removefailed', 'local_confluencebridge', $e->getMessage()), logger::WARNING);
            throw $e;
        }
    }

    /**
     * Give a permission. It is recorded first, because Confluence may give it although its answer gets lost.
     *
     * @param \stdClass $link Link row.
     * @param string $spacekey Space key.
     * @param array $row Permission.
     * @return void
     * @throws api_exception
     */
    private function add(\stdClass $link, string $spacekey, array $row): void {
        grant_store::add($link, $row);
        try {
            $this->client->add_space_permission(
                $spacekey,
                $row['subjecttype'],
                $row['identifier'],
                $row['operation'],
                $row['target']
            );
        } catch (api_exception $e) {
            if (!$e->is_outage()) {
                grant_store::forget($link, $row);
            }
            $this->note(get_string('sync_grantfailed', 'local_confluencebridge', [
                'permission' => $row['operation'] . ':' . $row['target'],
                'subject' => $row['subjecttype'] . ' ' . $row['identifier'],
                'problem' => $e->getMessage(),
            ]), logger::WARNING);
            throw $e;
        }
    }

    /**
     * Leaves out new permissions for people who cannot open the hidden course in Moodle.
     *
     * What Moodle granted while the course was visible stays, so hiding a course for a while takes nothing away.
     *
     * @param array $desired Desired rows.
     * @param array $managed Rows Moodle granted for this course earlier.
     * @return array
     */
    private function without_early_access(array $desired, array $managed): array {
        $granted = array_flip(array_map([permission_planner::class, 'key'], $managed));
        $context = \context_course::instance($this->course->id);
        $allowed = [];
        $waiting = [];
        foreach ($desired as $row) {
            $userid = (int) ($row['userid'] ?? 0);
            if (
                isset($granted[permission_planner::key($row)])
                    || ($userid && has_capability('moodle/course:viewhiddencourses', $context, $userid))
            ) {
                $allowed[] = $row;
            } else {
                $waiting[$row['subjecttype'] . ':' . $row['identifier']] = true;
            }
        }
        if ($waiting) {
            $this->note(get_string('sync_waiting', 'local_confluencebridge', count($waiting)));
        }
        return $allowed;
    }

    /**
     * Desired rows for groups mode: one group per mapped role.
     *
     * @param array $vars Template values.
     * @return array
     */
    private function desired_for_groups(array $vars): array {
        $rows = [];
        foreach ($this->rule['roles'] as $entry) {
            $name = key_generator::render($entry['group'], $vars);
            try {
                $groupid = $this->client->find_group_id($name);
            } catch (api_exception $e) {
                $this->groupsunknown = true;
                $this->note(get_string('sync_groupsunknown', 'local_confluencebridge', $e->getMessage()), logger::WARNING);
                $this->go_on($e, $this->lookupafter);
                return $rows;
            }
            if ($groupid === null || $groupid === '') {
                $this->note(
                    get_string('sync_nogroup', 'local_confluencebridge', $name),
                    logger::WARNING
                );
                continue;
            }
            $rows = array_merge($rows, permission_planner::expand('group', $groupid, $entry['level']));
        }
        return $rows;
    }

    /**
     * Desired rows for users mode: the strongest level per matched user.
     *
     * @param bool $search Whether to ask Confluence for accounts that are not known.
     * @return array
     */
    private function desired_for_users(bool $search): array {
        global $DB;
        $levelbyrole = [];
        foreach ($this->rule['roles'] as $entry) {
            $levelbyrole[$entry['role']] = $entry['level'];
        }
        if (!$levelbyrole) {
            return [];
        }
        $context = \context_course::instance($this->course->id);
        $sql = "SELECT ra.id, ra.userid, r.shortname
                  FROM {role_assignments} ra
                  JOIN {role} r ON r.id = ra.roleid
                  JOIN {user} u ON u.id = ra.userid AND u.deleted = 0 AND u.suspended = 0
                 WHERE ra.contextid = :ctx
                   AND EXISTS (SELECT 1
                                 FROM {user_enrolments} ue
                                 JOIN {enrol} e ON e.id = ue.enrolid
                                WHERE e.courseid = :courseid AND ue.userid = ra.userid
                                      AND ue.status = 0 AND e.status = 0
                                      AND ue.timestart <= :started AND (ue.timeend = 0 OR ue.timeend > :now))";
        $levels = [];
        $assignments = $DB->get_recordset_sql($sql, [
            'ctx' => $context->id, 'courseid' => $this->course->id, 'started' => time(), 'now' => time()]);
        foreach ($assignments as $ra) {
            if (isset($levelbyrole[$ra->shortname])) {
                $levels[$ra->userid][] = $levelbyrole[$ra->shortname];
            }
        }
        $assignments->close();
        $accounts = $this->accounts_for(array_keys($levels), $search);
        // Those with an answer need no exception: their account decides.
        $this->undecided = array_intersect_key(array_map([levels::class, 'strongest'], $levels), $this->undecided);
        $rows = [];
        $unmatched = 0;
        foreach ($levels as $userid => $userlevels) {
            if (empty($accounts[$userid])) {
                $unmatched++;
                continue;
            }
            foreach (permission_planner::expand('user', $accounts[$userid], levels::strongest($userlevels)) as $row) {
                $rows[] = $row + ['userid' => $userid];
            }
        }
        if ($this->waiting) {
            $this->note(get_string('sync_lookuplater', 'local_confluencebridge', $this->waiting), logger::WARNING);
        }
        $unmatched -= count($this->undecided);
        if ($unmatched) {
            $this->note(get_string('sync_unmatched', 'local_confluencebridge', $unmatched), logger::WARNING);
        }
        return $rows;
    }

    /**
     * Let another run follow after a problem, unless somebody has to correct the credentials first.
     *
     * @param api_exception $e The problem.
     * @param int $after Look up accounts of people after this user id.
     * @return void
     */
    private function go_on(api_exception $e, int $after): void {
        if ($e->status !== 401 && $e->concerns_all()) {
            $this->again = ['delay' => $e->status === 429 ? $e->wait() : self::RETRY, 'after' => $after];
        }
    }

    /**
     * Map Moodle users to Atlassian account ids.
     *
     * Order of trust: a person's own OAuth connection or an admin's manual entry always wins. Otherwise the
     * site's identity field is read (e-mail, username, a custom profile field, ...). If it holds an account id
     * it is used directly; if it holds an e-mail, Confluence is asked who has it. Results are cached and
     * refreshed when the field value changes.
     *
     * Whoever cannot be looked up in this run is noted as undecided.
     *
     * @param int[] $userids Moodle user ids.
     * @param bool $search Whether to ask Confluence.
     * @return array userid => accountid
     */
    private function accounts_for(array $userids, bool $search): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        $field = $this->site->identityfield ?: 'email';
        $mode = $this->site->identitymode ?: identity::MODE_EMAIL;
        $values = identity::values_for($userids, $field);

        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['siteid'] = $this->site->id;
        $rows = $DB->get_records_select('local_confluencebridge_account', "siteid = :siteid AND userid $insql", $params);
        $known = [];
        $stale = [];
        foreach ($rows as $row) {
            $value = identity::normalise($values[$row->userid] ?? '', $mode);
            $fresh = in_array($row->source, ['oauth', 'manual'], true)
                || ($value !== null && $row->sourcehash === identity::fingerprint($field, $mode, $value));
            if ($fresh) {
                $known[$row->userid] = $row->accountid;
            } else {
                $stale[$row->userid] = $row->id;
            }
        }
        if ($stale) {
            $DB->delete_records_list('local_confluencebridge_account', 'id', array_values($stale));
        }

        $lookups = 0;
        $last = $this->lookupafter;
        $problem = null;
        $stopped = !$search;
        $guard = new outage_guard();
        $lookupsallowed = $mode === identity::MODE_ACCOUNTID || get_config('local_confluencebridge', 'resolveemail') !== '0';
        $namefields = implode(',', \core_user\fields::get_name_fields());
        $missing = array_diff($userids, array_keys($known));
        sort($missing);
        $users = $missing ? $DB->get_records_list('user', 'id', $missing, '', 'id, ' . $namefields) : [];
        foreach ($missing as $userid) {
            $value = identity::normalise($values[$userid] ?? '', $mode);
            if ($value === null || !$lookupsallowed) {
                continue;
            }
            $accountid = $value;
            if ($mode === identity::MODE_EMAIL) {
                // Until there is an answer. Those up to "lookupafter" were asked for in an earlier run, perhaps without one.
                $this->undecided[$userid] = true;
                if ($stopped || $userid <= $this->lookupafter) {
                    continue;
                }
                if ($lookups++ >= self::MAX_LOOKUPS) {
                    $this->waiting++;
                    continue;
                }
                try {
                    $accountid = $this->client->find_account_id_by_email($value, fullname($users[$userid]));
                    $guard->answered();
                } catch (api_exception $e) {
                    $problem = $e;
                    $stopped = $guard->stops($e);
                    // The next run begins behind those who failed, because one of them may fail every time. Wrong credentials
                    // and a request limit say nothing about the person.
                    $last = in_array($e->status, [401, 429], true) ? $last : $userid;
                    continue;
                }
                $last = $userid;
                unset($this->undecided[$userid]);
                if (!$accountid) {
                    continue;
                }
            }
            $known[$userid] = $accountid;
            $DB->insert_record('local_confluencebridge_account', (object) [
                'userid' => $userid, 'siteid' => $this->site->id, 'accountid' => $accountid,
                'source' => $mode === identity::MODE_EMAIL ? 'email' : 'field',
                'sourcehash' => identity::fingerprint($field, $mode, $value), 'timecreated' => time()]);
        }
        if ($this->waiting) {
            $this->again = ['delay' => MINSECS, 'after' => $last];
        }
        if ($problem) {
            $this->note(get_string('sync_lookupfailed', 'local_confluencebridge', $problem->getMessage()), logger::WARNING);
            if ($stopped) {
                $this->go_on($problem, $last);
            }
        }
        return $known;
    }
}
