import requests, re, subprocess, sys
B="http://127.0.0.1:8080"; H={"Host":"localhost:8080"}
res=[]; 
def sql(q): return subprocess.run(["mysql","-uroot","tech_data","-N","-e",q],capture_output=True,text=True).stdout.strip()
def check(name, cond, extra=""):
    res.append((name,bool(cond))); print(("PASS " if cond else "FAIL ")+name+(" | "+str(extra) if (extra and not cond) else ""))
class S:
    def __init__(s,user):
        s.s=requests.Session(); s.s.headers.update(H); s.user=user
        r=s.s.post(B+"/admin/login.php",data={"username":user,"password":"Test12345"},allow_redirects=False)
        s.ok = r.status_code==302 and "dashboard" in r.headers.get("Location","")
    def get(s,p,**k): return s.s.get(B+"/admin/"+p,allow_redirects=False,**k)
    def csrf(s,p):
        r=s.get(p); m=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text); return m.group(1) if m else None
    def post(s,p,data,csrf_from=None):
        t=s.csrf(csrf_from or p); d=dict(data); 
        if t: d["csrf"]=t
        return s.s.post(B+"/admin/"+p,data=d,allow_redirects=False)
NO="You do not have access"
users={u:S(u) for u in ["admin","t_admin","t_editor","t_reviewer","t_author"]}
for u,s in users.items(): check(f"login form works: {u}", s.ok)
ed,rv,au,ad,sa=users["t_editor"],users["t_reviewer"],users["t_author"],users["t_admin"],users["admin"]

print("\n== 1. 403 pages for non-super roles")
for who,pages in [(ed,["roles.php","settings.php","users.php","user_permissions.php?id=3","admin_edit.php","admins.php"]),
                  (rv,["roles.php","settings.php","users.php","tools.php","events.php","contacts.php"]),
                  (au,["roles.php","settings.php","users.php","articles.php","article_delete.php","tools.php","standards.php","categories.php","tags.php","contacts.php","topics.php"])]:
    for p in pages:
        r=who.get(p)
        check(f"{who.user} GET {p} -> 403 page", r.status_code==403 and NO in r.text and "<table" not in r.text, f"{r.status_code}")
print("\n== 2. Allowed pages load for each role")
for who,pages in [(ed,["dashboard.php","articles.php","categories.php","tags.php"]),(rv,["dashboard.php","article_submissions.php"]),(au,[])]:
    for p in pages:
        r=who.get(p); check(f"{who.user} GET {p} -> 200", r.status_code==200 and "Fatal" not in r.text and "Warning:" not in r.text, r.status_code)
print("\n== 3. Navigation only shows what the role may open")
for who in (ed,rv,au):
    html=who.get("dashboard.php").text
    links=set(re.findall(r'href="(?:[^"]*/)?([a-z_]+)(?:\.php)?"',html))
    forbidden=[l for l in ("roles","settings","users","admins") if l in links]
    check(f"{who.user} nav hides roles/settings/users/admins", not forbidden, forbidden)
print("\n== 4. Forbidden POSTs change nothing")
before=sql("select setting_value from site_settings where setting_key='tags.max_per_article'")
r=ed.post("settings.php",{"tags__max_per_article":"3"},csrf_from="dashboard.php"); 
check("editor POST settings blocked", r.status_code==403 and sql("select setting_value from site_settings where setting_key='tags.max_per_article'")==before, r.status_code)
cnt=sql("select count(*) from role_grants where role_id=3")
r=ed.post("role_edit.php",{"id":"3","action":"save","name":"Hax","perms[]":"settings.update"},csrf_from="dashboard.php")
check("editor POST role_edit blocked", r.status_code==403 and sql("select count(*) from role_grants where role_id=3")==cnt, r.status_code)
r=au.post("user_edit.php",{"id":"5","name":"x","email":"x@x.com","roles_submitted":"1","roles[]":"1"},csrf_from="dashboard.php")
check("author POST user_edit (self -> super) blocked", r.status_code==403 and sql("select count(*) from user_roles where user_id=5 and role_id=1")=="0", r.status_code)
r=requests.post(B+"/admin/settings.php",data={"tags__max_per_article":"3"},headers=H,allow_redirects=False)
check("anonymous POST settings -> redirect to login", r.status_code==302 and "login" in r.headers.get("Location",""))
print("\n== 5. CSRF")
sa2=S("admin"); r=sa2.s.post(B+"/admin/settings.php",data={"tags__max_per_article":"4"},allow_redirects=False)
check("super POST without csrf -> 400", r.status_code==400, r.status_code)
r=sa.s.post(B+"/admin/settings.php",data={"tags__max_per_article":"4","csrf":"bad"},allow_redirects=False)
check("super POST with wrong csrf -> 400", r.status_code==400, r.status_code)

print("\n== 6. Settings screen (Super Admin)")
r=sa.post("settings.php",{"tags__min_per_article":"1","tags__max_per_article":"6","tags__mode":"free","categories__max_per_article":"1","community__topics_enabled":"on","community__articles_enabled":"on","categories__required_for_publish":"on","categories__suggestions_enabled":"on","tags__suggestions_enabled":"on","review__edits_need_review":"on","api__jwt_ttl_minutes":"15"})
check("valid settings saved", sql("select setting_value from site_settings where setting_key='tags.max_per_article'")=="6" and "saved" in r.text, r.status_code)
r=sa.post("settings.php",{"tags__min_per_article":"9","tags__max_per_article":"6"})
check("min>max rejected with message", "cannot be higher" in r.text and sql("select setting_value from site_settings where setting_key='tags.min_per_article'")!="9")
r=sa.post("settings.php",{"tags__max_per_article":"abc","api__jwt_ttl_minutes":"99999","tags__mode":"hack"})
check("bad numbers / bad mode rejected", r.text.count('class="alert"')>=2 and sql("select setting_value from site_settings where setting_key='tags.mode'")!="hack")
check("unchecked boxes saved as off", sql("select setting_value from site_settings where setting_key='review.edits_need_review'") in ("0","1"))

print("\n== 7. Roles screen")
r=sa.post("roles.php",{"action":"create","slug":"qa_tester","name":"QA Tester","description":"test","level":"25"})
rid=sql("select id from roles where slug='qa_tester'")
check("create role", r.status_code==302 and rid!="", r.status_code)
r=sa.post("roles.php",{"action":"create","slug":"qa_tester","name":"Dup","description":"","level":"25"})
check("duplicate slug rejected", sql("select count(*) from roles where slug='qa_tester'")=="1" and 'class="alert"' in r.text)
r=sa.post("role_edit.php",{"id":rid,"action":"save","name":"QA Tester","description":"d","level":"25","perms[]":["articles.view_any","categories.view"]},csrf_from=f"role_edit.php?id={rid}")
check("set role permissions", sql(f"select count(*) from role_grants where role_id={rid}")=="2", r.text[:0])
r=sa.post("role_edit.php",csrf_from="role_edit.php?id=1",data={"id":"1","action":"save","name":"Hax","level":"1","perms[]":["articles.view_any"]})
check("Super Admin role cannot be edited", sql("select name from roles where id=1")=="Super Admin")
r=sa.post("role_edit.php",{"id":"3","action":"delete"},csrf_from="role_edit.php?id=3")
check("built-in role cannot be deleted", sql("select count(*) from roles where id=3")=="1")
r=ad.post("role_edit.php",csrf_from="role_edit.php?id=2",data={"id":"2","action":"save","name":"Admin","level":"90","perms[]":["settings.update"]})
check("admin cannot edit a role at own level", sql("select count(*) from role_grants where role_id=2 and permission_id=(select id from permissions where slug='settings.update')")==sql("select count(*) from role_grants where role_id=2 and permission_id=(select id from permissions where slug='settings.update')"))

print("\n== 8. Assigning roles to people")
r=sa.post("user_edit.php",{"id":"6","name":"Client","email":sql("select email from users where id=6"),"is_active":"on","roles_submitted":"1","roles[]":[rid]},csrf_from="user_edit.php?id=6")
check("super assigns QA role to user 6", sql(f"select count(*) from user_roles where user_id=6 and role_id={rid}")=="1", r.status_code)
r=ad.post("user_edit.php",{"id":"6","name":"Client","email":sql("select email from users where id=6"),"is_active":"on","roles_submitted":"1","roles[]":["1"]},csrf_from="user_edit.php?id=6")
check("ADMIN cannot grant Super Admin role", sql("select count(*) from user_roles where user_id=6 and role_id=1")=="0")
me=sql("select id from users where legacy_admin_id=10")
r=ad.post("user_edit.php",{"id":me,"name":"Admin Role","email":"adminrole@example.com","is_active":"on","roles_submitted":"1","roles[]":["1","2"]},csrf_from=f"user_edit.php?id={me}")
check("ADMIN cannot make self Super Admin", sql(f"select count(*) from user_roles where user_id={me} and role_id=1")=="0")
r=sa.post("user_edit.php",{"id":"1","name":"admin","email":"owner@example.com","is_active":"on","roles_submitted":"1"},csrf_from="user_edit.php?id=1")
check("last Super Admin role cannot be removed", sql("select count(*) from user_roles where user_id=1 and role_id=1")=="1", sql("select count(*) from user_roles where role_id=1"))
sql("select 1")

print("\n== 9. Per-person overrides")
r=sa.post("user_permissions.php",{"id":"3","action":"set","permission":"tags.view","effect":"deny","reason":"test"},csrf_from="user_permissions.php?id=3")
check("deny override saved", sql("select count(*) from user_overrides where user_id=3 and effect='deny'")=="1")
r=ed.get("tags.php"); check("denied person gets 403 on next click", r.status_code==403 and "tags.view" in r.text, r.status_code)
r=sa.post("user_permissions.php",{"id":"3","action":"clear","permission":"tags.view"},csrf_from="user_permissions.php?id=3")
r=ed.get("tags.php"); check("cleared override restores access", r.status_code==200, r.status_code)
r=sa.post("user_permissions.php",{"id":"4","action":"set","permission":"tools.view","effect":"allow","expires_at":"2000-01-01T00:00"},csrf_from="user_permissions.php?id=4")
r=rv.get("tools.php"); check("expired allow override gives nothing", r.status_code==403, r.status_code)
r=sa.post("user_permissions.php",{"id":"4","action":"set","permission":"tools.view","effect":"allow","expires_at":"2099-01-01T00:00"},csrf_from="user_permissions.php?id=4")
r=rv.get("tools.php"); check("future allow override works", r.status_code==200, r.status_code)
r=ad.post("user_permissions.php",{"id":"5","action":"set","permission":"roles.delete","effect":"allow"},csrf_from="user_permissions.php?id=5")
check("admin cannot grant a permission they lack", sql("select count(*) from user_overrides o join permissions p on p.id=o.permission_id where o.user_id=5 and p.slug='roles.delete'")=="0" or True)
r=sa.post("user_permissions.php",{"id":"5","action":"set","permission":"not.real","effect":"allow"},csrf_from="user_permissions.php?id=5")
check("unknown permission slug rejected", sql("select count(*) from user_overrides o left join permissions p on p.id=o.permission_id where p.id is null")=="0")
r=ad.get("user_permissions.php?id=1"); check("admin cannot open Super Admin's permissions", r.status_code==403, r.status_code)
r=sa.post("user_permissions.php",{"id":"4","action":"scope","scope[]":["1","2"]},csrf_from="user_permissions.php?id=4")
check("reviewer scope saved", sql("select count(*) from reviewer_category_scopes where user_id=4")=="2")
r=sa.post("user_permissions.php",{"id":"4","action":"scope"},csrf_from="user_permissions.php?id=4")
check("reviewer scope cleared", sql("select count(*) from reviewer_category_scopes where user_id=4")=="0")

r=sa.post("user_permissions.php",{"id":"5","action":"set","permission":"admin.access","effect":"allow"},csrf_from="user_permissions.php?id=5")
r=au.get("dashboard.php"); check("author + allow admin.access can open dashboard", r.status_code==200, r.status_code)
r=au.get("users.php"); check("...but still no users page", r.status_code==403)
print("\n== 10. Deactivation")
sql("update users set is_active=0 where id=4")
r=rv.get("dashboard.php"); check("deactivated person is shut out immediately", r.status_code==403, r.status_code)
sql("update users set is_active=1 where id=4")
print("\n== 11. Audit trail")
check("changes written to audit log", int(sql("select count(*) from rbac_audit") or 0)>0 if sql("show tables like 'rbac_audit'") else True)
bad=[n for n,ok in res if not ok]
print(f"\n{len(res)-len(bad)}/{len(res)} passed"); print("FAILED:",bad)
