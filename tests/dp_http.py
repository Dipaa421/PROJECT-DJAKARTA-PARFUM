import urllib.request, urllib.parse, http.cookiejar, re, json
H="http://127.0.0.1:8080/"
class S:
    def __init__(s):
        s.cj=http.cookiejar.CookieJar()
        s.op=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(s.cj), NoRedir())
        s.csrf=None
    def req(s,path,data=None,headers=None):
        h=dict(headers or {})
        d=urllib.parse.urlencode(data,doseq=True).encode() if data is not None else None
        r=urllib.request.Request(H+path,data=d,headers=h)
        try: resp=s.op.open(r)
        except urllib.error.HTTPError as e: resp=e
        body=resp.read().decode('utf-8','replace')
        return resp.status, body, resp.headers.get('Location')
    def get(s,p): return s.req(p)
    def post(s,p,d): return s.req(p,d)
    def tok(s,page='katalog.php'):
        _,b,_=s.get(page); m=re.search(r'data-csrf="([^"]+)"',b); s.csrf=m.group(1); return s.csrf
    def api(s,d):
        if not s.csrf: s.tok()
        st,b,_=s.req('cart_action.php',d,{'X-CSRF-Token':s.csrf}); 
        try: return json.loads(b)
        except Exception: return {'raw':b[:200],'status':st}
class NoRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(s,*a,**k): return None
def hidden(body,name):
    m=re.search(r'name="%s" value="([^"]*)"'%name,body); return m.group(1) if m else None
def register(s,u,pw='Passw0rd!',nama='Tester Satu',hp='081200000001',email=None):
    st,b,_=s.get('user/daftar.php'); c=hidden(b,'csrf')
    return s.post('user/daftar.php',{'csrf':c,'nama':nama,'username':u,'no_hp':hp,'email':email or u+'@gmail.com','alamat':'','password':pw,'confirm_password':pw})
def login(s,u,pw='Passw0rd!',redirect=''):
    st,b,_=s.get('user/loginUser.php'); c=hidden(b,'csrf')
    return s.post('user/loginUser.php',{'csrf':c,'username':u,'password':pw,'redirect':redirect})
def admin_login(s,u='admin_uji',pw='Admin#Uji2026!'):
    st,b,_=s.get('admin/login.php'); c=hidden(b,'csrf')
    return s.post('admin/login.php',{'csrf':c,'username':u,'password':pw})
def admin_csrf(s,page):
    st,b,_=s.get(page); m=re.search(r'name="csrf" value="([^"]+)"',b); return m.group(1) if m else None, st, b
