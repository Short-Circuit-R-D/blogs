import requests,re,subprocess,glob,email
exec(open('/tmp/uitest.py').read().split('NO="You do not')[0])
B_="http://127.0.0.1:8080/admin/"
print("== B1 login limit")
def login(u,p,sess=None):
    s=sess or requests.Session(); s.headers.update(H)
    return s,s.post(B_+"login.php",data={"username":u,"password":p},allow_redirects=False)
for i in range(5):
    s,r=login("t_editor","wrong%d"%i); 
check("5 wrong passwords answered normally", "Incorrect" in r.text)
s,r=login("t_editor","Test12345"); check("6th try (even correct) is locked", "Too many failed" in r.text and r.status_code==200)
s,r=login("t_author","Test12345"); check("other username unaffected", r.status_code==302)
s,r=login("nobody-%d"%1,"x"); check("unknown user gets same generic error", "Incorrect" in r.text)
sql("delete from login_attempts")
for i in range(3): login("t_reviewer","bad")
s,r=login("t_reviewer","Test12345"); check("success under limit works", r.status_code==302)
s,r=login("t_reviewer","bad"); check("success cleared the counter (fresh 5 allowed)", "Incorrect" in r.text and sql("select attempts from login_attempts where attempts>0 order by attempts limit 1")!="" )
sql("delete from login_attempts")
print("== B2 staff role on creation")
sa=S("admin"); ad=S("t_admin")
r=sa.get("admin_edit.php"); check("new staff form shows role picker", 'name="staff_role"' in r.text)
opts=re.findall(r'<option value="(\d+)"[^>]*>([^<]+)</option>',r.text.split('staff_role')[1].split('</select>')[0])
check("super sees all roles incl Super Admin", any("Super" in n for _,n in opts), opts)
r=ad.get("admin_edit.php"); aopts=re.findall(r'<option value="(\d+)"[^>]*>([^<]+)</option>',r.text.split('staff_role')[1].split('</select>')[0])
check("admin does NOT see Super Admin or Admin roles", not any(n.strip() in("Super Admin","Admin") for _,n in aopts), aopts)
data={"name":"New Staff","email":"newstaff@example.com","username":"newstaff","staff_role":"3"}
r=sa.post("admin_edit.php",{**data,"id":"0","is_active":"on"})
check("create staff with Editor role", r.status_code==302 and sql("select count(*) from admin_users where username='newstaff'")=="1")
uid=sql("select u.id from users u join admin_users a on a.id=u.legacy_admin_id where a.username='newstaff'")
check("linked user created with the editor role", uid!="" and sql(f"select count(*) from user_roles where user_id={uid} and role_id=3")=="1")
r=sa.post("admin_edit.php",{"name":"No Role","email":"norole@example.com","username":"norole","id":"0","is_active":"on"})
check("creating without a role is rejected", sql("select count(*) from admin_users where username='norole'")=="0" and "Choose a role" in r.text)
r=ad.post("admin_edit.php",{"name":"Sneaky","email":"sneaky@example.com","username":"sneaky","staff_role":"1","id":"0","is_active":"on"})
check("admin cannot create a Super Admin", sql("select count(*) from admin_users where username='sneaky'")=="0")
# full invite flow
f=sorted(glob.glob('/tmp/mail_*.eml'))[-1]; m=email.message_from_binary_file(open(f,'rb')); body=""
for part in m.walk():
    if part.get_content_type()=="text/html": body=part.get_payload(decode=True).decode()
link=re.search(r'href="[^"]*confirm\?token=([a-f0-9]+)"',body); check("invite email sent to the new person", link and m['To']=="newstaff@example.com")
t=link.group(1); c=requests.Session(); c.headers.update(H)
c.post(B_+"confirm.php",data={"token":t,"password":"Staff12345","password_confirm":"Staff12345"})
s,r=login("newstaff","Staff12345"); check("new staff confirms and signs in", r.status_code==302 and "dashboard" in r.headers.get("Location",""))
d=s.get(B_+"dashboard.php",allow_redirects=False); check("new staff opens the dashboard (role works)", d.status_code==200, d.status_code)
d=s.get(B_+"roles.php",allow_redirects=False); check("...but not Roles (editor limits apply)", d.status_code==403)
bad=[n for n,ok in res if not ok]; print(f"\n{len(res)-len(bad)}/{len(res)} passed", bad)
