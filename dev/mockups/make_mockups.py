"""Renders the README mockups (PNG) from small HTML files. Run: python3 dev/mockups/make_mockups.py"""
import pathlib, html
from playwright.sync_api import sync_playwright

OUT = pathlib.Path(__file__).resolve().parents[2] / "docs" / "images"
OUT.mkdir(parents=True, exist_ok=True)

CSS = """
*{box-sizing:border-box}body{margin:0;background:#f3f5f7;font:14px/1.5 -apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1d2125}
.nav{background:#fff;border-bottom:1px solid #dee2e6;height:56px;display:flex;align-items:center;padding:0 22px;gap:22px}
.logo{font-weight:700;color:#f98012;font-size:20px}.nav a{color:#495057;text-decoration:none}.nav .sp{flex:1}
.av{width:32px;height:32px;border-radius:50%;background:#0f6cbf;color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px}
.wrap{display:flex}.side{width:230px;background:#fff;border-right:1px solid #dee2e6;min-height:620px;padding:16px 0}
.side div{padding:7px 22px;color:#495057}.side .on{background:#e8f1fa;color:#0f6cbf;border-left:3px solid #0f6cbf;padding-left:19px;font-weight:600}
.side .h{font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:#868e96;margin-top:10px}
.main{flex:1;padding:26px 34px}.main h1{font-size:26px;font-weight:400;margin:0 0 6px}.lead{color:#6a737b;margin:0 0 18px;max-width:760px}
.card{background:#fff;border:1px solid #dee2e6;border-radius:6px;padding:18px 20px;margin-bottom:16px}
table{border-collapse:collapse;width:100%;background:#fff;border:1px solid #dee2e6;border-radius:6px}
th{background:#f8f9fa;text-align:left;font-weight:600;padding:9px 12px;border-bottom:1px solid #dee2e6;font-size:13px;color:#495057}
td{padding:9px 12px;border-bottom:1px solid #eef0f2;vertical-align:top}tr:last-child td{border-bottom:0}
.btn{display:inline-block;border-radius:4px;padding:7px 14px;font-size:14px;border:1px solid #0f6cbf;background:#0f6cbf;color:#fff;margin-right:6px}
.btn.o{background:#fff;color:#0f6cbf}.btn.s{background:#fff;color:#495057;border-color:#ced4da}
.b{display:inline-block;border-radius:10px;padding:1px 9px;font-size:12px;color:#fff;font-weight:600}
.ok{background:#1b8a3d}.wa{background:#b87503}.er{background:#c3281b}.dr{background:#5b6b7b}.mu{background:#6c757d}
a.l{color:#0f6cbf;text-decoration:none}.muted{color:#6a737b}.small{font-size:12px}
.row{display:flex;gap:12px;margin-bottom:12px;align-items:flex-start}.row label{width:200px;padding-top:7px;color:#343a40;font-weight:600}
.in{flex:1;border:1px solid #ced4da;border-radius:4px;padding:7px 10px;background:#fff;max-width:520px;min-height:34px}
.in.t{min-height:92px;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:13px;line-height:1.5}
.hint{color:#6a737b;font-size:12px;margin:-6px 0 12px 212px;max-width:520px}.sec{font-size:15px;font-weight:700;margin:20px 0 12px;padding-top:6px;border-top:1px solid #e3e6e9;color:#343a40}
.pill{display:inline-block;background:#e8f1fa;color:#0f6cbf;border-radius:4px;padding:1px 7px;font-size:12px;font-family:ui-monospace,Menlo,monospace}
.conf{background:#fff;min-height:620px}.cside{width:260px;background:#f4f5f7;border-right:1px solid #dfe1e6;padding:18px 14px;min-height:620px}
.cside div{padding:6px 10px;border-radius:3px;color:#42526e}.cside .on{background:#deebff;color:#0052cc;font-weight:600}.cside .k{font-size:11px;color:#6b778c;text-transform:uppercase;margin:10px 10px 4px}
.cmain{flex:1;padding:30px 48px}.cmain h1{font-size:28px;font-weight:600;color:#172b4d;margin:0 0 14px}
.panel{background:#deebff;border-left:4px solid #4c9aff;border-radius:3px;padding:10px 14px;color:#172b4d;margin-bottom:18px}
.cnav{background:#0052cc;color:#fff;height:48px;display:flex;align-items:center;padding:0 18px;gap:18px;font-weight:600}
"""

def page(body, title="Moodle", side="", nav_right=""):
    return f"<!doctype html><meta charset=utf-8><style>{CSS}</style><body>{body}</body>"

def moodle(active, inner, crumbs="Site administration / Plugins / Local plugins / Confluence Bridge"):
    items = [("Confluence sites", "sites"), ("Rules", "rules"), ("Activity log", "logs"), ("Settings", "set")]
    side = "<div class=h>Confluence Bridge</div>" + "".join(f"<div class='{'on' if k==active else ''}'>{n}</div>" for n, k in items)
    side += "<div class=h>Other</div><div>General</div><div>Users</div><div>Courses</div><div>Server</div>"
    return page(f"<div class=nav><span class=logo>moodle</span><a>Home</a><a>Dashboard</a><a>My courses</a><a>Site administration</a><span class=sp></span><div class=av>NX</div></div>"
                f"<div class=wrap><div class=side>{side}</div><div class=main><div class='muted small' style='margin-bottom:10px'>{crumbs}</div>{inner}</div></div>")

shots = {}

shots["mock-sites"] = (1280, 560, moodle("sites", """
<h1>Confluence sites</h1><p class=lead>A site is one Confluence Cloud tenant. Add several if different parts of your organisation use different Confluence sites, then choose the site per rule.</p>
<p><span class=btn>Add Confluence site</span></p>
<table><tr><th>Name</th><th>Site address</th><th>Sign-in</th><th>Identify people by</th><th>Enabled</th><th></th></tr>
<tr><td>Faculty of Science</td><td>https://science-uni.atlassian.net</td><td>E-mail + API token</td><td>Profile field: Atlassian ID <span class='pill'>account id</span></td><td>Yes</td><td><a class=l>Test connection</a> | <a class=l>Edit</a> | <a class=l>Delete</a></td></tr>
<tr><td>Business School</td><td>https://bschool-uni.atlassian.net</td><td>OAuth 2.0 (3LO)</td><td>E-mail <span class='pill'>e-mail</span></td><td>Yes</td><td><a class=l>Test connection</a> | <a class=l>Edit</a> | <a class=l>Delete</a></td></tr>
<tr><td>Continuing Education</td><td>https://ce-uni.atlassian.net</td><td>E-mail + API token</td><td>Profile field: Work e-mail <span class='pill'>e-mail</span></td><td>No</td><td><a class=l>Test connection</a> | <a class=l>Edit</a> | <a class=l>Delete</a></td></tr></table>
<div style='margin-top:14px;background:#d4edda;border:1px solid #c3e6cb;color:#155724;border-radius:4px;padding:10px 14px'>Connection works.</div>
"""))

shots["mock-site-form"] = (1280, 760, moodle("sites", """
<h1>Edit Confluence site</h1>
<div class=row><label>Name</label><div class=in>Faculty of Science</div></div>
<div class=row><label>Site address</label><div class=in>https://science-uni.atlassian.net</div></div>
<div class=row><label>Sign-in method</label><div class=in>E-mail and API token ▾</div></div>
<div class=row><label>Atlassian account e-mail</label><div class=in>moodle-bot@science-uni.example</div></div>
<div class=row><label>API token</label><div class=in>••••••••••••••••••</div></div>
<div class=sec>Matching people to Atlassian accounts</div>
<div class=row><label>Identify people by</label><div class=in>Profile field: Atlassian ID ▾</div></div>
<div class=hint>E-mail, username, ID number, phone, institution, department, or <b>any custom profile field</b> your site has.</div>
<div class=row><label>The field contains</label><div class=in>The Atlassian account id itself (most reliable) ▾</div></div>
<div class=hint>Account id: used as is, no lookup. E-mail: Moodle asks Confluence who owns that address (only works where the address is visible).</div>
<div class=row><label>Enabled</label><div class=in style='max-width:30px'>☑</div></div>
<p><span class=btn>Save changes</span><span class='btn s'>Cancel</span></p>
"""))

shots["mock-rule"] = (1280, 940, moodle("rules", """
<h1>Edit rule</h1>
<div class=sec style='border:0;margin-top:0'>Where the rule applies</div>
<div class=row><label>Rule name</label><div class=in>Science: one space per course</div></div>
<div class=row><label>Confluence site</label><div class=in>Faculty of Science ▾</div></div>
<div class=row><label>Applies to</label><div class=in>Category (and below) ▾</div></div>
<div class=row><label>Category</label><div class=in>Faculty of Science ▾</div></div>
<div class=sec>Space and page</div>
<div class=row><label>What to create</label><div class=in>Own space per course ▾</div></div>
<div class=row><label>Space key</label><div class=in>SCI{id}</div></div>
<div class=row><label>Extra spaces courses may link to</label><div class=in>POLICY, LABSAFETY</div></div>
<div class=row><label>Create automatically</label><div class=in style='max-width:30px'>☑</div></div>
<div class=sec>Permissions</div>
<div class=row><label>Space permissions</label><div class=in>Give Confluence groups access ▾</div></div>
<div class=row><label>Role map</label><div class='in t'># role:level:group<br>editingteacher:edit:moodle-{shortname}-teachers<br>teacher:comment:moodle-{shortname}-teachers<br>student:view:moodle-{shortname}-students</div></div>
<p><span class=btn>Save changes</span><span class='btn s'>Cancel</span></p>
"""))

shots["mock-course"] = (1280, 600, page("""
<div class=nav><span class=logo>moodle</span><a>Home</a><a>Dashboard</a><a>My courses</a><span class=sp></span><div class=av>AS</div></div>
<div class=wrap><div class=side><div class=h>Analysis I</div><div>Course</div><div>Participants</div><div>Grades</div><div class=on>Confluence</div><div>More</div></div>
<div class=main><h1>Confluence</h1>
<div class=card><div style='font-weight:700;font-size:16px;margin-bottom:10px'>Connected Confluence space</div>
<table style='border:0'><tr><td class=muted style='width:170px'>Site</td><td>Faculty of Science</td></tr>
<tr><td class=muted>Space</td><td><a class=l>SCI42</a></td></tr>
<tr><td class=muted>Last sync</td><td><span class='b ok'>ok</span> <span class=muted>Sunday, 6 December 2026, 2:17 AM</span></td></tr></table>
<p style='margin:14px 0 0'><span class=btn>Read the course page</span><span class='btn s'>Open in Confluence</span></p></div>
<div style='font-weight:700;margin:6px 0'>Linked pages</div>
<ul style='margin-top:4px'><li><a class=l>Exam rules</a> <a class='l small'>Open in Confluence</a></li><li><a class=l>Lab safety briefing</a> <a class='l small'>Open in Confluence</a></li></ul>
<p><span class='btn o'>Sync now</span></p>
<div style='font-weight:700;margin:14px 0 8px'>Link another Confluence page</div>
<div class=row><label style='width:230px'>Confluence page address</label><div class=in>https://science-uni.atlassian.net/wiki/spaces/POLICY/pages/48211/Exam+rules</div></div>
<span class=btn>Link page</span></div></div>"""))

shots["mock-logs"] = (1280, 520, moodle("logs", """
<h1>Activity log</h1><p class=muted>all | ok | warning | error | dryrun</p>
<table><tr><th>Time</th><th>Status</th><th>Course</th><th>Action</th><th>Message</th></tr>
<tr><td>06 Dec 02:17</td><td><span class='b ok'>ok</span></td><td>42</td><td>sync</td><td>Created space SCI42. | Created page "Analysis I (ANA1)". | Changed permissions: +4 / -0, 0 already fine.</td></tr>
<tr><td>06 Dec 02:17</td><td><span class='b wa'>warning</span></td><td>57</td><td>sync</td><td>The Confluence group "moodle-LAB2-students" does not exist yet, so nothing was granted to it.</td></tr>
<tr><td>06 Dec 02:18</td><td><span class='b wa'>warning</span></td><td>63</td><td>sync</td><td>3 user(s) could not be matched to an Atlassian account and got no access. They can connect their account from their profile menu.</td></tr>
<tr><td>06 Dec 02:18</td><td><span class='b er'>error</span></td><td>71</td><td>sync</td><td>A page titled "Seminar Writing" already exists in the space. The plugin never overwrites pages it did not create.</td></tr>
<tr><td>05 Dec 16:02</td><td><span class='b dr'>dryrun</span></td><td>42</td><td>sync</td><td>Dry run: would create the space SCI42 (Analysis I).</td></tr></table>
"""))

shots["mock-confluence"] = (1280, 560, page("""
<div class=cnav><span>Confluence</span><span style='font-weight:400;opacity:.85'>Spaces</span><span style='font-weight:400;opacity:.85'>Create</span></div>
<div class=wrap conf><div class=cside><div style='font-weight:700;color:#172b4d;padding:4px 10px 12px'>Analysis I (SCI42)</div><div class=on>Analysis I (ANA1)</div><div>&nbsp;&nbsp;Lecture notes</div><div>&nbsp;&nbsp;Exam rules</div><div>&nbsp;&nbsp;Reading list</div><div class=k>Space settings</div><div>Permissions</div></div>
<div class=cmain><h1>Analysis I (ANA1)</h1>
<div class=panel>This page is written by Moodle and overwritten on every sync. To add your own material, create child pages below it.</div>
<h3 style='color:#172b4d'>Analysis I</h3><p>Limits, continuity, differentiation, and the Riemann integral.</p>
<p><a style='color:#0052cc'>Open the course in Moodle</a></p>
<h3 style='color:#172b4d'>Activities</h3>
<table><tr><th>Section</th><th>Activity</th><th>Type</th></tr><tr><td>Week 1</td><td><a style='color:#0052cc'>Sequences quiz</a></td><td>Quiz</td></tr><tr><td>Week 2</td><td><a style='color:#0052cc'>Problem set 1</a></td><td>Assignment</td></tr><tr><td>Week 3</td><td><a style='color:#0052cc'>Discussion: continuity</a></td><td>Forum</td></tr></table>
</div></div>"""))

shots["mock-permissions"] = (1280, 520, page("""
<div class=cnav><span>Confluence</span><span style='font-weight:400;opacity:.85'>Space settings</span></div>
<div style='padding:30px 48px;background:#fff;min-height:470px'><h1 style='font-size:24px;color:#172b4d;margin:0 0 6px'>Permissions: Analysis I (SCI42)</h1><p class=muted>Groups with access. Rows added by Moodle are tagged by the activity log, rows you add yourself stay untouched.</p>
<table><tr><th>Group</th><th>View</th><th>Comment</th><th>Add pages</th><th>Delete</th><th>Space admin</th></tr>
<tr><td>moodle-ANA1-teachers</td><td>✔</td><td>✔</td><td>✔</td><td>✔</td><td>✔</td></tr>
<tr><td>moodle-ANA1-assistants</td><td>✔</td><td>✔</td><td></td><td></td><td></td></tr>
<tr><td>moodle-ANA1-students</td><td>✔</td><td></td><td></td><td></td><td></td></tr>
<tr><td>confluence-admins <span class='muted small'>(set by a human, never touched)</span></td><td>✔</td><td>✔</td><td>✔</td><td>✔</td><td>✔</td></tr></table></div>"""))

with sync_playwright() as p:
    b = p.chromium.launch(args=["--no-sandbox"])
    for name, (w, h, content) in shots.items():
        pg = b.new_page(viewport={"width": w, "height": h}, device_scale_factor=1.5)
        pg.set_content(content)
        pg.screenshot(path=str(OUT / f"{name}.png"))
        print("wrote", name)
    b.close()
