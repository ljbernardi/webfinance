"""Testes de ponta a ponta contra o ZIP gerado. Uso: run.py <porta> <container-php> <container-db> <apache|embutido>"""
import base64,hashlib,hmac,html,http.client,json,re,socket,socketserver,struct,subprocess,sys,threading,time,zlib,urllib.parse as U
from concurrent.futures import ThreadPoolExecutor
PORT,PHP,DB,KIND=int(sys.argv[1]),sys.argv[2],sys.argv[3],sys.argv[4]
B='/financeiro/'; ROOT='/var/www/html/financeiro/'
fails=[];n=0
def ok(name,cond,info=''):
    global n;n+=1
    print(('ok   ' if cond else 'FALHA'),name,'' if cond else str(info)[:600],flush=True)
    if not cond: fails.append(name)
def sh(c,*a,inp=None): return subprocess.run(['docker','exec','-i',c,*a],input=inp,capture_output=True,text=True)
def sql(q):
    r=sh(DB,'mariadb','-N','-ugf','-psenha-teste','gf',inp=q); assert r.returncode==0,r.stderr
    return r.stdout.strip()
class C:
    def __init__(s,proto='https'): s.ck={};s.proto=proto
    def req(s,m,path,form=None,hdr=None):
        h={'Host':'exemplo.test','X-Forwarded-Proto':s.proto,'User-Agent':'teste'}
        if s.ck: h['Cookie']='; '.join(f'{k}={v}' for k,v in s.ck.items())
        b=None
        if form is not None: b=U.urlencode(form);h['Content-Type']='application/x-www-form-urlencoded'
        h.update(hdr or {})
        c=http.client.HTTPConnection('127.0.0.1',PORT,timeout=60);c.request(m,B+path,b,h);r=c.getresponse()
        t=r.read().decode('utf8','replace');s.set=r.headers.get_all('Set-Cookie') or []
        for x in s.set:
            k,v=x.split(';')[0].split('=',1)
            if v and v!='deleted': s.ck[k]=v
            else: s.ck.pop(k,None)
        s.st,s.h,s.t,s.loc=r.status,r.headers,t,r.headers.get('Location') or ''
        return s
    def get(s,p='',follow=True):
        s.req('GET',p)
        for _ in range(5):
            if follow and s.st in(302,303) and s.loc.startswith('index.php'): s.req('GET',s.loc)
        return s
    def csrf(s,page=None):
        if page is not None: s.get(page)
        m=re.search(r'name="_csrf" value="([^"]+)"',s.t); return m.group(1) if m else ''
    def post(s,r,form,page=None,follow=True):
        f=dict(form); f.setdefault('_csrf',s.csrf(page)); s.req('POST','index.php?r='+r,f); s.first=s.st
        if follow and s.st==303: s.get(s.loc)
        return s
def totp(sec,step=None):
    k=base64.b32decode(sec);step=int(time.time())//30 if step is None else step
    d=hmac.new(k,struct.pack('>Q',step),hashlib.sha1).digest();o=d[19]&15
    return str((struct.unpack('>I',d[o:o+4])[0]&0x7fffffff)%10**6).zfill(6)
# servidor SMTP mínimo
MAIL=[]; RECUSA=[]
class S(socketserver.StreamRequestHandler):
    def handle(s):
        w=lambda x:s.wfile.write((x+'\r\n').encode()); w('220 teste');d=False;buf=[]
        for l in s.rfile:
            l=l.decode('utf8','replace').rstrip('\r\n')
            if d:
                if l=='.': MAIL.append('\n'.join(buf));d=False;buf=[];w('250 ok')
                else: buf.append(l)
            elif l.upper().startswith('DATA') and RECUSA: w('554 recusado')
            elif l.upper().startswith('DATA'): d=True;w('354 ok')
            elif l.upper().startswith('QUIT'): w('221 ok');return
            else: w('250 ok')
def mailtext():
    m=MAIL[-1]; b=m.split('\n\n',1)[1]
    if 'base64' in m.split('\n\n',1)[0]: b=base64.b64decode(b).decode()
    elif 'quoted-printable' in m: import quopri;b=quopri.decodestring(b).decode()
    return b
srv=socketserver.ThreadingTCPServer(('0.0.0.0',0),S);srv.daemon_threads=True;threading.Thread(target=srv.serve_forever,daemon=True).start()

A,E,L,X='ana@exemplo.test','edu@exemplo.test','lia@exemplo.test','xavier@exemplo.test'
PW={A:'girafa lenta come nuvem',E:'trator azul dorme cedo',L:'pedra canta sob chuva',X:'janela velha gosta milho'}
NAME={A:'Ana Alves',E:'Edu Prado',L:'Lia Costa',X:'Xavier Luz'}
SEC={}
# ---------- instalador
c=C('http').get(); ok('instalador recusa HTTP sem criptografia','HTTPS' in c.t and 'name="key"' not in c.t)
c=C().get(); ok('instalador abre em HTTPS',c.st==200 and 'name="key"' in c.t,c.t)
key=re.search(r'INSTALACAO: (\w+)',sh(PHP,'cat',ROOT+'app/storage/chave-instalacao.php').stdout).group(1)
ok('chave não vaza na página nem na URL',key not in c.t and key not in C().get('app/storage/chave-instalacao.php').t)
form=dict(key=key,db_host=DB,db_port='3306',db_name='gf',db_user='gf',db_pass='senha-teste',name=NAME[A],email=A,password=PW[A],password2=PW[A],space='Casa <b>x</b>',kind='casa',smtp_host='')
c=C(); c.req('POST','index.php',{**form,'key':'0'*32}); ok('chave errada é recusada',c.st==422 and 'Chave de instala' in c.t)
c.req('POST','index.php',{**form,'password':'123456789012','password2':'123456789012'}); ok('senha fraca é recusada na instalação',c.st==422)
c.req('POST','index.php',{**form,'db_pass':'xq7-invalida'}); ok('erro de banco não mostra detalhes',c.st==422 and 'SQLSTATE' not in c.t and 'xq7-invalida' not in c.t,c.t)
c.req('POST','index.php',form)
if KIND!='apache':
    ok('MariaDB antigo pede confirmação','accept_old' in c.t and sql("show tables")=='',c.t); c.req('POST','index.php',{**form,'accept_old':'1'})
ok('instalação conclui','Instalação concluída' in c.t,c.t)
c.req('POST','index.php',form); ok('instalador se bloqueia','Instalação concluída' not in c.t and c.st in(403,405,404),(c.st,c.t))
ok('chave apagada e config privada',sh(PHP,'ls',ROOT+'app/storage/chave-instalacao.php').returncode!=0 and sh(PHP,'stat','-c','%a',ROOT+'app/config/config.php').stdout.strip()=='600')
ip=json.loads(subprocess.run(['docker','inspect',PHP],capture_output=True,text=True).stdout)[0]['NetworkSettings']['Networks']; gw=list(ip.values())[0]['Gateway']
# servidor de cotações
import http.server
KR={'XXBTZUSD':'50000.0','XETHZUSD':'1500','USDTZUSD':'1.0','USDCUSD':'0.999','BNBUSD':'460','XXRPZUSD':'0.8','SOLUSD':'60','TRXUSD':'0.287186','HYPEUSD':'68.7','XZECZUSD':'798'}
CB={'BRL':'5.5','EUR':'0.9','JPY':'160','USD':'1','BTC':'0.00001','USDT':'1.0','DOGE':'10','GBP':'-1','CHF':'abc'}
QT={'kraken':{'error':[],'result':{k:{'c':[v,'1']} for k,v in KR.items()}},'coinbase':{'data':{'currency':'USD','rates':CB}}}; QH=[]
class QS(http.server.BaseHTTPRequestHandler):
    def do_GET(s):
        k=s.path.strip('/'); QH.append((k,dict(s.headers))); v=QT.get(k); b=v if isinstance(v,bytes) else json.dumps(v).encode()
        s.send_response(200 if v is not None else 503); s.end_headers()
        try: s.wfile.write(b)
        except OSError: pass
    def do_POST(s):
        q=s.rfile.read(int(s.headers['Content-Length'])); TSQ.append((q,dict(s.headers))); b=TSA[0](q)
        s.send_response(200 if b else 503); s.end_headers(); s.wfile.write(b or b'')
    def log_message(s,*a): pass
# autoridade de carimbo de tempo de mentira, com raiz própria
import tempfile,os
TD=tempfile.mkdtemp(); TSQ=[]
def ossl(*a,inp=None): r=subprocess.run(['openssl',*a],input=inp,capture_output=True,cwd=TD); assert r.returncode==0,r.stderr.decode(); return r.stdout
def autoridade(k):
    open(f'{TD}/{k}.ext','w').write('extendedKeyUsage=critical,timeStamping\n'); ossl('req','-x509','-newkey','rsa:2048','-nodes','-keyout',f'{k}r.key','-out',f'{k}r.pem','-subj',f'/CN=Raiz {k}','-days','30')
    ossl('req','-newkey','rsa:2048','-nodes','-keyout',f'{k}.key','-out',f'{k}.csr','-subj',f'/CN=Carimbo {k}'); ossl('x509','-req','-in',f'{k}.csr','-CA',f'{k}r.pem','-CAkey',f'{k}r.key','-CAcreateserial','-out',f'{k}.pem','-days','20','-extfile',f'{k}.ext')
    open(f'{TD}/{k}.cnf','w').write(f'[tsa]\ndefault_tsa=t\n[t]\nserial={TD}/{k}.serial\ncrypto_device=builtin\nsigner_cert={TD}/{k}.pem\nsigner_key={TD}/{k}.key\nsigner_digest=sha256\ndefault_policy=1.2.3.4\ndigests=sha256\n'); open(f'{TD}/{k}.serial','w').write('01')
    def responde(q):
        open(f'{TD}/{k}.tsq','wb').write(q); ossl('ts','-reply','-config',f'{k}.cnf','-queryfile',f'{k}.tsq','-out',f'{k}.tsr'); return open(f'{TD}/{k}.tsr','rb').read()
    return responde
certa=autoridade('certa'); TSA=[certa]
qsrv=http.server.ThreadingHTTPServer(('0.0.0.0',0),QS);threading.Thread(target=qsrv.serve_forever,daemon=True).start()
def smtp(): 
    subprocess.run(['docker','cp','-q',f'{TD}/certar.pem',f'{PHP}:/tmp/raiz.pem'],check=True); sh(PHP,'chmod','644','/tmp/raiz.pem'); sql("insert into gf_settings values('carimbo','0') on duplicate key update v='0'")  # ligado só na parte dele
    sh(PHP,'php','-r',"$f='%sapp/config/config.php';$c=require $f;$c['cotacao']=['kraken'=>'http://%s:%d/kraken','coinbase'=>'http://%s:%d/coinbase'];$c['carimbo']=['url'=>'http://%s:%d/tsa','raiz'=>'/tmp/raiz.pem'];$c['smtp']=['host'=>'%s','port'=>%d,'security'=>'none','user'=>'','pass'=>'','from'=>'sis@exemplo.test'];file_put_contents($f,'<?php return '.var_export($c,true).';');"%(ROOT,gw,qsrv.server_address[1],gw,qsrv.server_address[1],gw,qsrv.server_address[1],gw,srv.server_address[1]))
    time.sleep(5)  # o opcache pode levar alguns segundos para notar o arquivo novo
    sql('delete from gf_audit_stamps')  # com internet, a instalação já carimbou na DigiCert
# ---------- arquivos e cabeçalhos
secret=sh(PHP,'php','-r',"echo (require '%sapp/config/config.php')['app_key'];"%ROOT).stdout
paths=['app/config/config.php','app/src/App.php','app/migrations/001.php','app/vendor/autoload.php','app/views/login.php','app/storage/logs/erros-%s.php'%time.strftime('%Y-%m',time.gmtime())]
if KIND=='apache': paths+=['app/vendor/composer/installed.json','MANUAL.md','.htaccess','app/','assets/','app/storage/']
for p in paths:
    c=C().req('GET',p); ok('arquivo interno não vaza: '+p,(KIND!='apache' or c.st in(403,404)) and secret not in c.t and 'SQLSTATE' not in c.t and '<?php' not in c.t and 'Index of' not in c.t,(c.st,c.t))
c=C('http').req('GET','index.php'); ok('HTTP vira HTTPS',c.st==302 and c.loc.startswith('https://exemplo.test/'))
c=C().get(); H=c.h
ok('cabeçalhos de segurança',"default-src 'none'" in H['Content-Security-Policy'] and H['X-Frame-Options']=='DENY' and H['X-Content-Type-Options']=='nosniff' and 'max-age' in H['Strict-Transport-Security'] and H['Cache-Control']=='no-store' and not H['X-Powered-By'],H)
ok('cookie protegido',all(x in c.set[0].lower() for x in('secure','httponly','samesite=lax','path=/financeiro/')) if c.set else 'gf_sessao' in c.ck,c.set)
# ---------- login
def unlock(): sql('delete from gf_rate_limits')
def login1(em,pw=None,cl=None):
    cl=cl or C(); return cl.post('entrar.enviar',{'email':em,'password':pw or PW[em]},'index.php?r=entrar')
def enroll(cl,em):
    SEC[em]=re.search(r'<code>([A-Z2-7 ]+)</code>',cl.t).group(1).replace(' ','')
    cl.post('ativar.enviar',{'code':totp(SEC[em])}); return re.findall(r'<code>([A-Z2-7]{4}-[A-Z2-7]{4}-[A-Z2-7]{4})</code>',cl.t)
def fresh(em): sql(f"update gf_users set totp_last_step=0 where email='{em}'")
def full(em,pw=None):
    cl=login1(em,pw); fresh(em); cl.post('codigo.enviar',{'code':totp(SEC[em])}); return cl
c=login1(A,'senha errada aqui'); m1=re.search(r'role="alert">([^<]+)',c.t).group(1)
c=login1('ninguem@exemplo.test','x'); ok('mensagem igual para conta inexistente',re.search(r'role="alert">([^<]+)',c.t).group(1)==m1)
unlock()
def t(em):
    v=[]
    for _ in range(4):
        cl=C();cl.csrf('index.php?r=entrar');f={'_csrf':cl.csrf(),'email':em,'password':'errada errada'};s=time.time();cl.req('POST','index.php?r=entrar.enviar',f);v.append(time.time()-s)
    return sorted(v)[1]
a,b=t(A),t('nada@exemplo.test'); ok('tempo igual para conta inexistente',abs(a-b)<0.6*max(a,b) and min(a,b)>.08,(a,b)); unlock()
c=C();c.csrf('index.php?r=entrar');c.req('POST','index.php?r=entrar.enviar',{'email':A,'password':PW[A],'_csrf':'x'}); ok('formulário forjado é recusado',c.st==403)
n0=sql('select count(*) from gf_sessions');c=C();c.csrf('index.php?r=entrar');C().get('index.php?r=esqueci');ok('abrir as telas de entrada não grava sessão no banco',sql('select count(*) from gf_sessions')==n0 and 'gf_sessao' not in c.ck and all(x in c.set[0].lower() for x in('gf_visita','secure','httponly','samesite=lax')),c.set)
d=C();d.ck={'gf_visita':'a'*43};d.req('POST','index.php?r=entrar.enviar',{'email':A,'password':PW[A],'_csrf':c.csrf()});ok('código do formulário de outra visita não serve',d.st==403)
old=c.ck.get('gf_sessao');c.post('entrar.enviar',{'email':A,'password':PW[A]})
ok('primeiro acesso exige ativar o autenticador','svg' in c.t and 'ativar' in c.t,c.t); ok('sessão muda no login',c.ck['gf_sessao']!=old)
for r in('inicio','seguranca','espaco&id=1'): 
    d=C();d.ck=dict(c.ck);d.req('GET','index.php?r='+r);ok('sem 2ª etapa não entra: '+r,d.st==303 and 'codigo' in d.loc,(d.st,d.loc))
c.post('ativar.enviar',{'code':'000000'}); ok('código errado não ativa','incorreto' in c.t)
RC=enroll(c,A); ok('ativa e mostra 10 códigos',len(RC)==10,c.t); c.get(); ok('entra no sistema','Meus espaços' in c.t)
ok('nome com HTML aparece como texto','<b>x</b>' not in c.t and '&lt;b&gt;x' in c.t)
ana=c
ok('segredo do autenticador cifrado no banco',SEC[A] not in sql('select totp_secret from gf_users'))
ok('token da sessão não fica no banco',ana.ck['gf_sessao'] not in sql('select * from gf_sessions'))
c=login1(A); code=totp(SEC[A],int(sql(f"select totp_last_step from gf_users where email='{A}'"))); c.post('codigo.enviar',{'code':code}); ok('código já usado é recusado','já usado' in c.t,c.t)
c=login1(A); ok('senha certa com 2FA pede código','r=codigo.enviar' in c.t); d=C();d.ck=dict(c.ck);d.req('GET','index.php?r=ativar');ok('não dá para reativar por cima',d.st==303)
c.post('codigo.enviar',{'code':RC[0].lower()}); ok('código de recuperação entra','Meus espaços' in c.t,c.t)
c=login1(A); c.post('codigo.enviar',{'code':RC[0]}); ok('código de recuperação só vale uma vez','incorreto' in c.t)
# corrida: mesmo código em 8 sessões ao mesmo tempo
unlock();S8=[]
for _ in range(8): unlock();S8.append(login1(A))
unlock();fresh(A);code=totp(SEC[A]);fs=[(x,{'code':code,'_csrf':x.csrf()}) for x in S8]
with ThreadPoolExecutor(8) as p: r=list(p.map(lambda z:z[0].req('POST','index.php?r=codigo.enviar',z[1]).loc,fs))
ok('mesmo código em 8 pedidos simultâneos entra só uma vez',sum('inicio' in x for x in r)==1,r); unlock()
for i in range(6): c=login1(A,'errada errada %d'%i)
ok('bloqueia após 5 senhas erradas',c.st==429 or c.first==429,(c.st,c.first)); c=login1(A); ok('bloqueio vale também para a senha certa',c.first==429); unlock()
c=login1(A)
for i in range(9): c.post('codigo.enviar',{'code':'%06d'%i},'index.php?r=codigo')
ok('bloqueia após 8 códigos errados',c.first==429,c.first); unlock()
for inj in["' OR '1'='1","ana@exemplo.test'-- ","\" OR 1=1#"]:
    c=login1(inj,"' OR '1'='1"); ok('injeção de SQL no login: '+inj,'incorretos' in c.t)
c=C();c.req('POST','index.php?r=entrar.enviar',{'email[]':'x','password[a]':'y'}); ok('campo em formato inesperado não quebra',c.st in(303,403),c.st)
c=C().req('GET','index.php?r=nao.existe'); ok('rota inexistente',c.st==404); c.req('GET','index.php?r[]=a'); ok('rota em lista',c.st in(303,200,404),c.st)
c=C().req('GET','index.php?r=espaco.remover&id=1&user=1'); ok('ação por link é recusada',c.st==405)
# ---------- convites e permissões
smtp(); sql('update gf_orgs set seal_mail=0; alter table gf_orgs alter seal_mail set default 0')  # o selo semanal é testado no fim
def invite(cl,wid,em,role):
    n_=len(MAIL); who=next(k for k,v in NAME.items() if v in cl.get('index.php?r=seguranca').t); cl.post('espaco.convidar',{'id':wid,'email':em,'role':role,'current':PW[who]},f'index.php?r=espaco&id={wid}')
    if len(MAIL)>n_: ok('com e-mail, o link do convite não aparece na tela','id="link"' not in cl.t and 'convite&amp;t=' not in cl.t); return re.search(r't=([\w-]{43})',mailtext().replace('=\n','')).group(1)
    m=re.search(r'id="link" class="break">([^<]+)',cl.t); return U.parse_qs(U.urlparse(html.unescape(m.group(1))).query)['t'][0] if m else None
def register(tok,em):
    cl=C();cl.post('convite.cadastrar',{'t':tok,'name':NAME[em],'password':PW[em],'password2':PW[em]},'index.php?r=convite&t='+tok);enroll(cl,em);return cl.get()
tk=invite(ana,1,E,'editor'); ok('convite por e-mail',tk and len(MAIL)==1 and tk in mailtext().replace('=\n',''),MAIL[-1:])
ok('token do convite não fica no banco',tk not in sql('select * from gf_invites'))
edu=register(tk,E); ok('convidado cria conta e vê o espaço','Casa' in edu.t,edu.t)
c=C().req('GET','index.php?r=convite&t='+tk); ok('convite usado não vale de novo',c.st==404)
lia=register(invite(ana,1,L,'leitor'),L)
# xavier tem espaço próprio; entra por convite e é removido
xav=register(invite(ana,1,X,'editor'),X); ana.post('organizacao.criar',{'name':'Loja','email':X,'current':PW[A]},'index.php?r=administracao'); ox=sql("select id from gf_orgs where name='Loja'"); ok('administrador do sistema cria a organização e define quem administra','Organização criada' in ana.t and ox=='2' and sql(f'select u.email,g.admin from gf_org_members g join gf_users u on u.id=g.user_id where g.org_id={ox}')==X+'\t1',ana.t[-600:]); xav.post('espaco.criar',{'o':ox,'name':'Loja do Xavier','kind':'negocio'},f'index.php?r=inicio&o={ox}'); xw=re.search(r'espaco.registro&amp;id=(\d+)',xav.t).group(1)
uid={e_:sql(f"select id from gf_users where email='{e_}'") for e_ in(A,E,L,X)}
ana.post('espaco.remover',{'id':1,'user':uid[X]},'index.php?r=espaco&id=1'); ok('administrador remove pessoa','Pessoa removida' in ana.t); ana.post('organizacao.remover',{'o':1,'user':uid[X]},'index.php?r=organizacao&o=1'); ok('remove também da organização','Pessoa removida' in ana.t and sql(f'select group_concat(org_id) from gf_org_members where user_id={uid[X]}')==ox)
xav.get('index.php?r=espaco&id=1'); ok('removido perde o acesso na hora',xav.st==404)
for who,cl in(('dona de outro espaço',ana),('editor',edu),('leitor',lia)):
    cl.get('index.php?r=espaco&id='+xw); ok(f'{who} não vê espaço alheio',cl.st==404 and 'Xavier' not in cl.t)
def deny(cl,who,r,f,codes):
    cl.csrf('index.php?r=seguranca'); before=sql('select * from gf_members order by 1,2;select * from gf_org_members order by 1,2;select * from gf_orgs;select * from gf_workspaces;select id,workspace_id,email from gf_invites'); cl.post(r,f,follow=False)
    ok(f'{who} não pode {r}',cl.st in codes and before==sql('select * from gf_members order by 1,2;select * from gf_org_members order by 1,2;select * from gf_orgs;select * from gf_workspaces;select id,workspace_id,email from gf_invites'),(cl.st,cl.t))
pend=invite(ana,1,'novo@exemplo.test','leitor'); pid=sql("select id from gf_invites where email='novo@exemplo.test'")
for cl,who,wid,cd in((edu,'editor',1,[403]),(lia,'leitor',1,[403]),(xav,'estranho',1,[404]),(ana,'administradora de outro espaço',xw,[404])):
    deny(cl,who,'espaco.salvar',{'id':wid,'name':'invadido','version':1},cd)
    deny(cl,who,'espaco.convidar',{'id':wid,'email':'z@exemplo.test','role':'admin'},cd)
    deny(cl,who,'espaco.papel',{'id':wid,'user':uid[E],'role':'admin'},cd)
    deny(cl,who,'espaco.remover',{'id':wid,'user':uid[A] if wid==1 else uid[X]},cd)
    deny(cl,who,'espaco.cancelar-convite',{'id':wid,'invite':pid},cd)
    cl.get(f'index.php?r=espaco.registro&id={wid}'); ok(f'{who} não lê o registro',cl.st in cd)
deny(xav,'dono de outro espaço (convite cruzado)','espaco.cancelar-convite',{'id':xw,'invite':pid},[404])
deny(xav,'dono de outro espaço (membro cruzado)','espaco.papel',{'id':xw,'user':uid[E],'role':'admin'},[404])
edu.get('index.php?r=espaco&id=1'); ok('editor não vê e-mails dos outros',A not in edu.t and 'Ana Alves' in edu.t)
deny(ana,'administradora com papel inventado','espaco.papel',{'id':1,'user':uid[E],'role':'dono'},[303])
deny(ana,'última administradora saindo','espaco.remover',{'id':1,'user':uid[A]},[303])
deny(ana,'última administradora se rebaixando','espaco.papel',{'id':1,'user':uid[A],'role':'leitor'},[303])
lia.csrf('index.php?r=convite&t='+pend); lia.csrf('index.php?r=seguranca'); lia.post('convite.aceitar',{'t':pend},follow=False); ok('convite de outro e-mail é recusado',lia.st==403)
# ---------- uso simultâneo
ana.post('espaco.papel',{'id':1,'user':uid[E],'role':'admin','current':PW[A]},'index.php?r=espaco&id=1')
ana.get('index.php?r=espaco&id=1');edu.get('index.php?r=espaco&id=1');v=re.search(r'name="version" value="(\d+)"',ana.t).group(1)
f=[(ana,{'id':1,'version':v,'name':'Casa da Ana','_csrf':ana.csrf()}),(edu,{'id':1,'version':v,'name':'Casa do Edu','_csrf':edu.csrf()})]
with ThreadPoolExecutor(2) as p: list(p.map(lambda z:z[0].req('POST','index.php?r=espaco.salvar',z[1]),f))
ana.get('index.php?r=espaco&id=1');edu.get('index.php?r=espaco&id=1'); msg=[('Nome salvo' in q.t,'Outra pessoa alterou' in q.t) for q in(ana,edu)]
ok('duas edições simultâneas: uma salva e a outra é avisada',sorted(msg)==[(False,True),(True,False)],msg)
bad=0
for _ in range(6):
    sql(f"update gf_org_members set admin=1 where org_id=1 and user_id in({uid[A]},{uid[E]})"); unlock()
    f=[(ana,{'o':1,'user':uid[A],'role':'membro','_csrf':ana.csrf('index.php?r=seguranca')}),(edu,{'o':1,'user':uid[E],'role':'membro','_csrf':edu.csrf('index.php?r=seguranca')})]
    with ThreadPoolExecutor(2) as p: st=list(p.map(lambda z:z[0].req('POST','index.php?r=organizacao.papel',z[1]).st,f))
    if sql("select count(*) from gf_org_members where org_id=1 and admin=1")!='1' or 500 in st: bad+=1
ok('dois administradores saindo juntos nunca deixam a organização sem administrador',bad==0,bad)
sql(f"update gf_org_members set admin=(user_id={uid[A]}) where org_id=1;update gf_members set role='editor' where workspace_id=1 and user_id={uid[E]}")
with ThreadPoolExecutor(12) as p: st=list(p.map(lambda i:(lambda q:(q.st,'Lia Costa' in q.t))((lambda z:(setattr(z,'ck',dict([ana,edu,lia][i%3].ck)),z.get('index.php?r=espaco&id=1'))[1])(C())),range(90)))
ok('90 acessos de 3 pessoas ao mesmo tempo sem erro',all(s==(200,True) for s in st),set(st))
# ---------- etapa 2: contas, cartões e lançamentos
unlock()
D=lambda s:int(sql(s) or 0)
import datetime as DT
TZ=DT.timezone(DT.timedelta(hours=-3));HOJE=DT.datetime.now(TZ).date();MES=HOJE.strftime('%Y-%m')
def addm(m,k): y,mm=map(int,m.split('-'));t=y*12+mm-1+k;return f'{t//12}-{t%12+1:02d}'
def P(cl,r,f,ws=1,page=None): return cl.post(r,{'e':ws,**f},page or f'index.php?r=contas&e={ws}')
def fig(cl,m,ws=1):
    cl.get(f'index.php?r=mes&e={ws}&mes={m}'); return [int(re.sub(r'\D','',x))*(-1 if '-' in x else 1) for x in re.findall(r'<dd class="[^"]*">([^<]+)|<dd>([^<]+)',cl.t) for x in[x[0] or x[1]]]
cat=lambda n_,ws=1:sql(f"select id from gf_categories where workspace_id={ws} and name='{n_}'")
P(edu,'conta.salvar',{'name':'Banco A','kind':'corrente','opening':'1.000,10','opening_date':'2025-01-01'}); ok('editor cria conta','Conta salva' in edu.t,edu.t)
P(edu,'conta.salvar',{'name':'Carteira','kind':'dinheiro','opening':'-50','opening_date':'2025-01-01'})
P(edu,'conta.salvar',{'name':'Banco A','kind':'corrente','opening':'0','opening_date':'2025-01-01'}); ok('nome repetido é recusado','Já existe' in edu.t)
P(edu,'cartao.salvar',{'name':'Cartão X','closing_day':'10','due_day':'17','limit':'5000'})
P(edu,'cartao.salvar',{'name':'Cartão Y','closing_day':'28','due_day':'5','limit':''})
a1,a2=(sql(f"select id from gf_accounts where name='{x}'") for x in('Banco A','Carteira')); k1,k2=(sql(f"select id from gf_cards where name='{x}'") for x in('Cartão X','Cartão Y'))
def lanca(cl,tipo,desc,val,data,onde,ct,ws=1,**x): return P(cl,'lancamento.criar',{'type':tipo,'description':desc,'amount':val,'date':data,'where':onde,'category':ct,'paid':'1',**x},ws)
lanca(edu,'receita','Salário','3.000,00','2025-03-05','c'+a1,cat('Salário')); ok('lança receita','Lançamento salvo' in edu.t,edu.t)
lanca(edu,'despesa','Mercado','70+138,50','2025-03-06','c'+a1,cat('Alimentação')); ok('soma no campo de valor',D("select amount_cents from gf_entries where description='Mercado'")==20850)
P(edu,'lancamento.criar',{'type':'transferencia','description':'Saque','amount':'100','date':'2025-03-07','from':a1,'to':a2,'paid':'1'})
f=fig(ana,'2025-03'); ok('transferência não conta como entrada nem saída',f==[95010,300000,20850,95010+300000-20850],f)
b=dict(re.findall(r'<td>(Banco A|Carteira)</td><td class="num">R\$ (-?[\d.,]+)',ana.t)); ok('saldo por conta',b=={'Banco A':'3.691,60','Carteira':'50,00'},b)
# faturas: datas ao redor do fechamento
from decimal import Decimal
def inv(d): return sql(f"select date_format(invoice_month,'%Y-%m') from gf_entries where description='{d}' order by id limit 1")
for i,(k,dt,esp) in enumerate([(k1,'2025-04-09','2025-04'),(k1,'2025-04-10','2025-05'),(k2,'2025-01-27','2025-02'),(k2,'2025-02-27','2025-03'),(k2,'2025-02-28','2025-04'),(k2,'2025-12-30','2026-02')]):
    lanca(edu,'despesa',f'fech{i}','1','%s'%dt,'k'+k,cat('Diversos')); ok(f'compra de {dt} cai na fatura {esp}',inv(f'fech{i}')==esp,inv(f'fech{i}'))
sql("delete from gf_entries where description like 'fech%'")
lanca(edu,'despesa','Geladeira','1.000,00','2025-05-02','k'+k1,cat('Habitação'),parts='3',first='1',amount_is='total')
r=sql("select concat(part,':',amount_cents,':',date_format(invoice_month,'%Y-%m')) from gf_entries where description='Geladeira' order by part").split(); ok('parcelas fecham o total sem perder centavo',r==['1:33334:2025-05','2:33333:2025-06','3:33333:2025-07'],r)
lanca(edu,'despesa','Celular','327,45','2025-05-02','k'+k1,cat('Diversos'),parts='5',first='4',amount_is='parcela'); r=sql("select concat(part,':',amount_cents,':',date_format(invoice_month,'%Y-%m')) from gf_entries where description='Celular' order by part").split(); ok('compra em andamento começa na parcela certa',r==['4:32745:2025-05','5:32745:2025-06'],r)
f=fig(ana,'2025-05'); ok('compra no cartão conta como saída no mês da fatura',f[2]==33334+32745,f)
F=lambda m:f'index.php?r=fatura&e=1&cartao={k1}&mes={m}'
pay=lambda cl,m,v,**x:P(cl,'fatura.pagar',{'cartao':k1,'mes':m,'from':a1,'date':'2025-05-17','amount':v,**x},page=F(m))
pay(edu,'2025-05','700'); ok('não deixa pagar mais que a fatura','Falta pagar só R$ 660,79' in edu.t,edu.t)
for nome,x in [('conta vazia',''),('conta inexistente','999999')]:
    pay(edu,'2025-05','300',**{'from':x}); ok('fatura com '+nome+' pede a conta na mesma tela',edu.first==303 and edu.st==200 and 'Selecione a conta para pagar a fatura.' in edu.t and 'Registrar pagamento' in edu.t and D("select count(*) from gf_entries where type='fatura'")==0,(edu.first,edu.st,edu.t))
ok('campo da conta é obrigatório na fatura',re.search(r'<select id="s-from" name="from" required',edu.t),edu.t)
P(edu,'lancamento.criar',{'type':'transferencia','description':'sem contas','amount':'1','date':'2025-03-07','from':'','to':''}); ok('transferência sem conta mostra aviso',edu.first==422 and 'Escolha uma conta.' in edu.t,edu.first)
P(edu,'fixa.salvar',{'type':'despesa','description':'sem conta','amount':'1','day':'1','where':'','category':cat('Diversos'),'start':MES}); ok('conta fixa sem conta mostra aviso',edu.st in(200,422) and 'Escolha uma conta ou um cartão.' in edu.t,(edu.first,edu.st))
pay(edu,'2025-05','300'); ok('pagamento parcial','Pagamento registrado' in edu.t and '360,79' in edu.t)
g=[(q,{'e':1,'cartao':k1,'mes':'2025-05','from':a1,'date':'2025-05-17','amount':'360,79','_csrf':q.csrf('index.php?r=contas&e=1')}) for q in(ana,edu)]
with ThreadPoolExecutor(2) as p: list(p.map(lambda z:z[0].req('POST','index.php?r=fatura.pagar',z[1]),g))
ok('duas pessoas pagando a mesma fatura: só um pagamento vale',D("select sum(amount_cents) from gf_entries where type='fatura'")==66079)
f=fig(ana,'2025-05'); ok('pagar a fatura não conta a saída de novo',f[2]==66079 and f[3]==f[0]-66079,f)
# edição simultânea de lançamento
mid=sql("select id from gf_entries where description='Mercado'"); ed=f'index.php?r=lancamento&e=1&id={mid}'
def ef(cl,**x): cl.get(ed);v=re.search(r'name="version" value="(\d+)"',cl.t).group(1);return {'e':1,'id':mid,'version':v,'description':'Mercado','amount':'208,50','date':'2025-03-06','where':'c'+a1,'category':cat('Alimentação'),'paid':'1','_csrf':cl.csrf(),**x}
g=[(ana,ef(ana,amount='111,11')),(edu,ef(edu,amount='222,22'))]
with ThreadPoolExecutor(2) as p: st=list(p.map(lambda z:z[0].req('POST','index.php?r=lancamento.salvar',z[1]).st,g))
lost=[z for z,s_ in zip(g,st) if s_==409]; ok('edição simultânea: uma salva e a outra é avisada',sorted(st)==[303,409],st)
q,ff=lost[0]; ok('aviso mostra o valor salvo e mantém o digitado',('111,11' in q.t and '222,22' in q.t and 'salvou este lançamento' in q.t),q.t)
v=re.search(r'name="version" value="(\d+)"',q.t).group(1); q.req('POST','index.php?r=lancamento.salvar',{**ff,'version':v,'_csrf':q.csrf()}); ok('depois do aviso dá para salvar por cima',q.st==303 and D(f'select amount_cents from gf_entries where id={mid}')==int(ff['amount'].replace(',','')))
v=sql(f'select version from gf_entries where id={mid}'); P(edu,'lancamento.excluir',{'id':mid,'version':int(v)-1}); ok('não exclui o que outra pessoa acabou de mudar',sql(f'select deleted_at from gf_entries where id={mid}')=='NULL')
P(edu,'lancamento.excluir',{'id':mid,'version':v}); ok('exclui e oferece desfazer','Desfazer' in edu.t and D(f'select count(*) from gf_entries where id={mid} and deleted_at is not null')==1)
P(edu,'lancamento.restaurar',{'id':mid}); ok('desfaz a exclusão','restaurado' in edu.t)
ge=sql("select id from gf_entries where description='Geladeira' and part=2"); edu.get(f'index.php?r=lancamento&e=1&id={ge}'); v=re.search(r'name="version" value="(\d+)"',edu.t).group(1)
edu.post('lancamento.salvar',{'e':1,'id':ge,'version':v,'description':'Geladeira nova','amount':'300','date':'2025-05-02','where':'k'+k1,'category':cat('Habitação'),'invoice':'2025-06','scope':'proximas'}); r=sql("select concat(part,':',description,':',amount_cents) from gf_entries where description like 'Geladeira%' order by part").split('\n'); ok('altera esta parcela e as próximas',r==['1:Geladeira:33334','2:Geladeira nova:30000','3:Geladeira nova:30000'],r)
# contas fixas
P(edu,'fixa.salvar',{'type':'despesa','description':'Luz','amount':'200','day':'31','where':'c'+a1,'category':cat('Habitação'),'start':addm(MES,-1)}); ok('cria conta fixa','Conta fixa criada' in edu.t and 'Luz' in edu.t,edu.t)
P(edu,'fixa.salvar',{'type':'despesa','description':'Streaming','amount':'44,90','day':'5','where':'k'+k1,'category':cat('Entretenimento'),'start':MES})
cs=[]
for i in range(9): z=C();z.ck=dict([ana,edu,lia][i%3].ck);cs.append(z)
with ThreadPoolExecutor(9) as p: st=list(p.map(lambda z:z.req('GET',f'index.php?r=mes&e=1&mes={addm(MES,2)}').st,cs))
ok('9 acessos simultâneos não duplicam conta fixa',set(st)=={200} and D("select count(*) from gf_entries where description='Luz'")==4 and D("select count(*) from gf_entries where description='Streaming'")==3,(st,sql("select description,count(*) from gf_entries where recurring_id is not null group by 1")))
import calendar
y,mm=map(int,addm(MES,2).split('-'));ok('dia 31 recua no mês curto',sql(f"select max(date) from gf_entries where description='Luz'")==f'{y}-{mm:02d}-{calendar.monthrange(y,mm)[1]}')
ana.get('index.php?r=mes&e=1'); ok('pendente de mês anterior é avisado','ainda sem pagamento' in ana.t and 'Luz' in ana.t)
hoje=lambda:sum(D(f"select coalesce(sum(if(type='receita',1,-1)*amount_cents),0) from gf_entries where account_id is not null and type<>'transferencia' and paid=1 and deleted_at is null and date<='{HOJE}'") for _ in[0])
old=hoje(); lz=sql(f"select id from gf_entries where description='Luz' and recurring_month='{MES}-01'"); P(edu,'lancamento.pagar',{'id':lz,'version':1}); ok('marcar como pago muda o saldo de hoje',hoje()==old-20000 and sql(f'select date from gf_entries where id={lz}')<=str(HOJE))
fx=sql("select id from gf_recurring where description='Luz'"); fv=sql(f'select version from gf_recurring where id={fx}')
tb=sql(f"select id from gf_entries where description='Luz' and recurring_month='{addm(MES,1)}-01'"); P(edu,'lancamento.excluir',{'id':tb,'version':1})
P(edu,'fixa.salvar',{'id':fx,'version':fv,'description':'Luz','amount':'250','day':'15','where':'c'+a1,'category':cat('Habitação'),'from_date':addm(MES,1)+'-01'},page=f'index.php?r=fixas&e=1'); edu.get(f'index.php?r=mes&e=1&mes={addm(MES,3)}')
r=sql("select concat(date_format(recurring_month,'%Y-%m'),':',amount_cents) from gf_entries where description='Luz' and deleted_at is null order by 1").split(); ok('mudança vale do mês seguinte em diante e o mês excluído não volta',r==[f'{addm(MES,-1)}:20000',f'{MES}:20000',f'{addm(MES,2)}:25000',f'{addm(MES,3)}:25000'],r)
P(edu,'cadastro.arquivar',{'what':'conta','id':a1,'version':1}); ok('conta em uso por conta fixa não arquiva','contas fixas ativas' in edu.t)
P(edu,'fixa.alternar',{'id':fx}); edu.get(f'index.php?r=mes&e=1&mes={addm(MES,5)}'); ok('encerrar para de lançar',D(f"select count(*) from gf_entries where description='Luz' and deleted_at is null and recurring_month>'{MES}-01'")==0)
P(edu,'cadastro.arquivar',{'what':'conta','id':a1,'version':1}); ok('conta com saldo não arquiva','não está zerado' in edu.t)
# entradas inválidas
base=dict(type='despesa',description='x',amount='1',date='2025-03-01',where='c'+a1,category=cat('Diversos'))
n0=D('select count(*) from gf_entries')
for nome,x in [('valor negativo',{'amount':'-5'}),('valor zero',{'amount':'0'}),('valor em texto',{'amount':'1e9'}),('valor enorme',{'amount':'99999999999+99999999999'}),('data impossível',{'date':'2025-02-30'}),('data antes da conta',{'date':'2024-12-31'}),('sem categoria',{'category':''}),('categoria de receita em despesa',{'category':cat('Salário')}),('sem conta',{'where':''}),('parcelas demais',{'where':'k'+k1,'parts':'500'}),('descrição vazia',{'description':' '}),('tipo fatura forjado',{'type':'fatura','where':'','category':''})]:
    P(edu,'lancamento.criar',{**base,**x},page='index.php?r=lancamento.novo&e=1'); ok('recusa '+nome,edu.st==422 and D('select count(*) from gf_entries')==n0,(edu.st))
ok('formulário volta preenchido depois do erro','name="description"' in edu.t)
xss='<img src=x onerror=alert(1)>"\''; lanca(edu,'despesa',xss,'1','2025-03-08','c'+a1,cat('Diversos')); ana.get('index.php?r=mes&e=1&mes=2025-03'); u1=ana.t; ana.get('index.php?r=lancamento.novo&e=1'); ok('HTML na descrição aparece como texto','<img src=x' not in u1+ana.t and '&lt;img' in u1)
# separação entre espaços e papéis
P(xav,'conta.salvar',{'name':'Caixa da loja','kind':'corrente','opening':'0','opening_date':'2025-01-01'},ws=xw); xa=sql("select id from gf_accounts where name='Caixa da loja'"); xc=cat('Vendas',xw)
P(xav,'cartao.salvar',{'name':'Cartão loja','closing_day':'1','due_day':'8'},ws=xw); xk=sql("select id from gf_cards where name='Cartão loja'")
lanca(xav,'receita','Venda secreta','10','2025-03-01','c'+xa,xc,ws=xw); xe=sql("select id from gf_entries where description='Venda secreta'"); snap=lambda:sql('select * from gf_entries order by id;select * from gf_accounts;select * from gf_cards;select * from gf_categories;select * from gf_recurring')
S0=snap()
for x in({'where':'c'+xa},{'where':'k'+xk},{'category':xc},{'person':uid[X]}): P(edu,'lancamento.criar',{**base,**x}); ok('não usa cadastro de outro espaço: '+str(list(x)),snap()==S0 and edu.first==422,edu.first)
P(edu,'lancamento.criar',{'type':'transferencia','description':'desvio','amount':'1','date':'2025-03-01','from':a1,'to':xa}); ok('não transfere para conta de outro espaço',snap()==S0)
GET=['mes','contas','cartoes','fixas','categorias','lancamento.novo',f'lancamento&id={xe}',f'fatura&cartao={xk}']
for rr in GET: edu.req('GET',f'index.php?r={rr}&e={xw}'); ok(f'estranho não abre {rr}',edu.st==404)
edu.req('GET',f'index.php?r=lancamento&e=1&id={xe}'); ok('não abre lançamento alheio pelo próprio espaço',edu.st==404); edu.req('GET',f'index.php?r=fatura&e=1&cartao={xk}'); ok('não abre fatura alheia pelo próprio espaço',edu.st==404)
W={'lancamento.criar':base,'lancamento.salvar':{**base,'id':mid,'version':1},'lancamento.excluir':{'id':mid,'version':99},'lancamento.restaurar':{'id':mid},'lancamento.pagar':{'id':mid,'version':1},'fatura.pagar':{'cartao':k1,'mes':'2025-06','from':a1,'date':'2025-06-01','amount':'1'},'conta.salvar':{'name':'z','kind':'corrente','opening':'1','opening_date':'2025-01-01'},'cartao.salvar':{'name':'z','closing_day':1,'due_day':9},'fixa.salvar':{'type':'despesa','description':'z','amount':'1','day':1,'where':'c'+a1,'category':cat('Diversos'),'start':MES},'fixa.alternar':{'id':fx},'categoria.salvar':{'name':'z','type':'despesa'},'cadastro.arquivar':{'what':'conta','id':a2,'version':1}}
S0=snap()
for rr,ff in W.items():
    lia.csrf('index.php?r=seguranca'); lia.post(rr,{'e':1,**ff},follow=False); ok(f'leitor não pode {rr}',lia.st==403 and snap()==S0,lia.st)
    xav.csrf('index.php?r=seguranca'); xav.post(rr,{'e':1,**ff},follow=False); ok(f'estranho não pode {rr}',xav.st==404 and snap()==S0,xav.st)
for rr,ff in [('lancamento.salvar',{**base,'where':'c'+xa,'category':xc,'id':mid,'version':1}),('lancamento.excluir',{'id':mid,'version':2}),('lancamento.pagar',{'id':mid,'version':1}),('fatura.pagar',{'cartao':k1,'mes':'2025-06','from':xa,'date':'2025-06-01','amount':'1'}),('conta.salvar',{'id':a1,'version':1,'name':'z','kind':'corrente','opening':'1','opening_date':'2025-01-01'}),('cartao.salvar',{'id':k1,'version':1,'name':'z','closing_day':1,'due_day':9}),('fixa.alternar',{'id':fx}),('categoria.salvar',{'id':cat('Diversos'),'version':1,'name':'z'}),('cadastro.arquivar',{'what':'conta','id':a2,'version':1})]:
    xav.csrf('index.php?r=seguranca'); xav.post(rr,{'e':xw,**ff},follow=False); ok(f'item alheio pelo próprio espaço: {rr}',snap()==S0 and xav.st in(404,303),xav.st)
r=sh(DB,'mariadb','-ugf','-psenha-teste','gf',inp=f"insert into gf_entries(workspace_id,type,date,description,amount_cents,account_id,category_id,paid,created_at,updated_at) values(1,'despesa','2025-01-01','x',1,{xa},{cat('Diversos')},1,now(),now())"); ok('o próprio banco recusa misturar espaços','foreign key' in r.stderr.lower(),r.stderr)
lia.get('index.php?r=mes&e=1&mes=2025-03'); ok('leitor consulta sem botões de edição',lia.st==200 and 'lancamento.novo' not in lia.t and 'Mercado' in lia.t)
ana.get('index.php?r=mes&e=1&mes=2025-05&categoria='+cat('Habitação')); ok('filtro por categoria inclui compras do cartão','Geladeira' in ana.t and 'Celular' not in ana.t.split('Lançamentos</h2>')[1].split('</form>')[1])
with ThreadPoolExecutor(6) as p:
    cs=[]
    for i in range(24): z=C();z.ck=dict([ana,edu][i%2].ck);z.tok=[ana,edu][i%2].csrf('index.php?r=contas&e=1') if i<2 else cs[i%2].tok;cs.append(z)
    b0=D(f"select count(*) from gf_entries where description='sim'"); st=list(p.map(lambda z:z.req('POST','index.php?r=lancamento.criar',{**base,'e':1,'description':'sim','amount':'0,01','_csrf':z.tok}).st,cs))
ok('24 lançamentos simultâneos de duas pessoas são todos gravados',set(st)=={303} and D("select count(*) from gf_entries where description='sim'")==24,st)
unlock()
# ---------- etapa 3: empréstimos, investimentos e importação (dados inventados)
import io,zipfile
c1=lambda t:re.sub(r'\s+',' ',html.unescape(re.sub(r'<[^>]+>',' ',t)))
Lp=lambda i,ws=1:f'index.php?r=emprestimo&e={ws}&id={i}'
new=dict(direction='fornecido',name='Bia Teste',amount='1.000,00',date='2025-03-10'); g0=fig(ana,'2025-03')
P(edu,'emprestimo.criar',{**new,'from':a1}); l1=sql("select id from gf_loans where name='Bia Teste'"); ok('cria empréstimo fornecido','Empréstimo salvo' in edu.t and '1.000,00' in edu.t,edu.t)
g=fig(ana,'2025-03'); ok('emprestar mexe no saldo, mas não é despesa',g[1:3]==g0[1:3] and g[3]==g0[3]-100000,(g0,g))
move=lambda cl,i,v,**x:P(cl,'emprestimo.movimento',{'id':i,'move':'pagamento','amount':v,'date':'2025-03-20','from':a1,**x},page=Lp(i))
move(edu,l1,'330',interest='30'); g=fig(ana,'2025-03'); ok('pagamento com juros: só os juros são entrada',g[1]==g0[1]+3000 and g[3]==g0[3]-100000+33000,g)
edu.get(Lp(l1)); ok('juros não abatem a dívida','700,00' in edu.t); move(edu,l1,'700,01'); ok('não aceita receber mais que o devido','Falta pagar só R$ 700,00' in edu.t); move(edu,l1,'10',interest='11'); ok('juros não passam do pagamento','não podem passar' in edu.t)
qs=[(q,{'e':1,'id':l1,'move':'pagamento','amount':'700','date':'2025-03-21','_csrf':q.csrf('index.php?r=contas&e=1')}) for q in(ana,edu)]
with ThreadPoolExecutor(2) as p: list(p.map(lambda z:z[0].req('POST','index.php?r=emprestimo.movimento',z[1]),qs))
ok('dois pagamentos simultâneos do mesmo empréstimo: só um vale',D(f"select sum(amount_cents-interest_cents) from gf_entries where loan_id={l1} and type='emp_entra'")==100000)
ok('movimento sem conta não mexe no saldo',fig(ana,'2025-03')[3]==g0[3]-100000+33000)
P(edu,'emprestimo.criar',{**new,'name':'Banco Teste','direction':'tomado','amount':'500','from':''}); l2=sql("select id from gf_loans where name='Banco Teste'"); move(edu,l2,'100',**{'from':''}); edu.get(Lp(l2)); ok('empréstimo tomado abate o que foi pago','400,00' in edu.t and 'pegou emprestado' in edu.t)
mv=sql(f"select max(id) from gf_entries where loan_id={l2}"); edu.get(Lp(l2)); P(edu,'lancamento.excluir',{'id':mv,'version':1},page=Lp(l2)); ok('excluir o pagamento devolve a dívida','Movimento excluído' in edu.t and edu.t.count('500,00')>=2,edu.t)
edu.req('GET',f'index.php?r=lancamento&e=1&id={sql(f"select min(id) from gf_entries where loan_id={l1}")}'); ok('movimento não abre no formulário comum',edu.st==404)
for nome,x in[('valor vazio',{'amount':''}),('data futura',{'date':'2098-01-01'}),('conta de outro espaço',{'from':xa}),('sem nome',{'name':''})]: n0=D('select count(*) from gf_loans')+D('select count(*) from gf_entries'); P(edu,'emprestimo.criar',{**new,**x}); ok('empréstimo recusa '+nome,D('select count(*) from gf_loans')+D('select count(*) from gf_entries')==n0)
P(edu,'investimento.salvar',{'name':'Tesouro Teste','kind':'renda_fixa','owner':'Ana'}); i1=sql("select id from gf_investments where name='Tesouro Teste'"); Ip=lambda i,ws=1:f'index.php?r=investimento&e={ws}&id={i}'
inv3=lambda r,**x:P(edu,'investimento.'+r,{'id':i1,'date':'2025-04-01','from':a1,**x},page=Ip(i1)); g0=fig(ana,'2025-04')
inv3('movimento',move='aplicacao',amount='1000'); g=fig(ana,'2025-04'); ok('aplicar tira da conta, mas não é despesa',g[1:3]==g0[1:3] and g[3]==g0[3]-100000,(g0,g))
inv3('valor',amount='1.050,00',date='2025-04-30'); inv3('movimento',move='resgate',amount='50',date='2025-05-02'); inv3('movimento',move='aplicacao',amount='200',date='2025-05-03',**{'from':''}); t=c1(edu.t); ok('valor atual soma o que veio depois do último valor informado','1.200,00' in t and re.search(r'Resultado\s+R\$ 50,00',t),t)
edu.get('index.php?r=investimentos&e=1'); ok('lista de investimentos mostra o total','1.200,00' in edu.t)
xivs="insert into gf_investments(workspace_id,name,kind,updated_at) values(%s,'Segredo','outro',now());insert into gf_loans(workspace_id,direction,name,updated_at) values(%s,'fornecido','Segredo',now())"%(xw,xw); sql(xivs); xi=sql("select id from gf_investments where name='Segredo'"); xl=sql("select id from gf_loans where name='Segredo'")
snap3=lambda:snap()+sql('select * from gf_loans;select * from gf_investments;select * from gf_investment_values;select id,status,md5(data) from gf_imports')
S0=snap3()
for r_ in('emprestimos','investimentos',f'emprestimo&id={xl}',f'investimento&id={xi}'): edu.req('GET',f'index.php?r={r_}&e={xw}'); ok(f'estranho não abre {r_.split("&")[0]}',edu.st==404)
for r_ in(f'emprestimo&id={xl}',f'investimento&id={xi}'): edu.req('GET',f'index.php?r={r_}&e=1'); ok(f'{r_.split("&")[0]} alheio não abre pelo próprio espaço',edu.st==404)
W3={'emprestimo.criar':new,'emprestimo.salvar':{'id':l1,'version':1,'name':'z'},'emprestimo.movimento':{'id':l1,'move':'mais','amount':'1','date':'2025-03-20'},'investimento.salvar':{'name':'z','kind':'outro'},'investimento.movimento':{'id':i1,'move':'aplicacao','amount':'1','date':'2025-03-20'},'investimento.valor':{'id':i1,'amount':'1','date':'2025-03-20'}}
IMP={'importar.enviar':{},'importar.cancelar':{},'importar.gravar':{'id':1},'importar.desfazer':{'id':1}}
for rr,ff in {**W3,**IMP}.items():
    for cl,who,cd in((lia,'leitor',403),(xav,'estranho',404))+(((edu,'editor',403),) if rr in IMP else ()):
        cl.csrf('index.php?r=seguranca'); cl.post(rr,{'e':1,**ff},follow=False); ok(f'{who} não pode {rr}',cl.st==cd and snap3()==S0,cl.st)
for rr in('emprestimo.salvar','emprestimo.movimento','investimento.salvar','investimento.movimento','investimento.valor'):
    xav.csrf('index.php?r=seguranca'); xav.post(rr,{'e':xw,**W3[rr],'id':i1 if 'inv' in rr else l1,'version':1},follow=False); ok(f'item alheio pelo próprio espaço: {rr}',snap3()==S0 and xav.st in(303,404),xav.st)
edu.req('GET','index.php?r=importar&e=1'); ok('só administrador abre a importação',edu.st==403)
# planilha inventada, montada à mão
def col(i): return chr(64+i) if i<=26 else chr(64+(i-1)//26)+chr(65+(i-1)%26)
def xl_(sheets,**extra):
    b=io.BytesIO(); z=zipfile.ZipFile(b,'w',zipfile.ZIP_DEFLATED); esc=lambda t:html.escape(t); NS='xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
    z.writestr('xl/workbook.xml',f'<workbook {NS} xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'+''.join(f'<sheet name="{esc(n_)}" sheetId="{i}" r:id="rId{i}"/>' for i,n_ in enumerate(sheets,1))+'</sheets></workbook>')
    z.writestr('xl/_rels/workbook.xml.rels','<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'+''.join(f'<Relationship Id="rId{i}" Target="worksheets/sheet{i}.xml"/>' for i in range(1,len(sheets)+1))+'</Relationships>')
    for i,(n_,rows) in enumerate(sheets.items(),1):
        x='';
        for r_,cs_ in sorted(rows.items()):
            x+=f'<row r="{r_}">'+''.join(f'<c r="{col(k)}{r_}" t="inlineStr"><is><t>{esc(v)}</t></is></c>' if isinstance(v,str) else f'<c r="{col(k)}{r_}"><f>1+1</f><v>{v}</v></c>' for k,v in sorted(cs_.items()) if v is not None)+'</row>'
        z.writestr(f'xl/worksheets/sheet{i}.xml',f'<?xml version="1.0"?><worksheet {NS}><sheetData>{x}</sheetData></worksheet>')
    for k,v in extra.items(): z.writestr(k.replace('__','/')+'.xml',v)
    z.close(); return b.getvalue()
def block(R,r_,c_,label,ini,rows,cards=()):
    put=lambda q,*v:[R.setdefault(q,{}).__setitem__(c_+k,x) for k,x in enumerate(v) if x is not None]
    put(r_,label,None,None,'Saldo Inicial',ini); put(r_+1,'Categoria','Descrição','Crédito','Débito','Saldo')
    for i,x in enumerate(rows): put(r_+2+i,*x)
    q=r_+30
    for nome,itens in cards:
        put(q,'Cartão '+nome,None,label,'Valor total',sum(x[2] for x in itens)); put(q+1,'Categoria','Local','Valor','Núm. de parcelas','Núm. Parcela')
        for i,x in enumerate(itens): put(q+2+i,*x)
        q+=20
XSS='<b>Forro</b>'
R={}
block(R,1,1,'Janeiro',100.0,[('Renda','Salário Padaria',1000.0,0,1100.0),('Aposentadoria','Previdência Bia',0,200.0,900.0),(None,'Cartão Azul',None,150.0,750.0),*[(None,None,0,33.0,750.0-33*k) for k in(1,2,3)],('Ajuste',None,0,5.0,745.0)],[('Azul',[('Casa','TV',100.0,3.0,1.0),(None,XSS,50.0)])])
block(R,1,7,'Fevereiro',745.0,[('Alimentação','Mercado Sol',0,45.0,700.0),(None,'Cartão Azul',0,100.0,600.0),('Investimentos','Fundo Reserva',None,20.0,600.0)],[('Azul',[('Casa','TV',100.0,3.0,2.0)])])
block(R,1,13,'Março de 2025',650.0,[(None,'Resgate de Aplicação',10.0,None,660.0),(None,'Beat pagou',40.0,None,700.0),(None,'Cartão Azul',None,120.0,580.0)],[('Azul',[('Casa','TV',100.0,3.0,3.0)])])
MN=['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro']; N={}
block(N,1,1,MN[HOJE.month-1],580.0,[('Habitação','Luz',None,80.0,500.0),(None,'Cartão Azul',None,90.0,410.0)],[('Azul',[(None,'Sofá',90.0,2.0,1.0)])])
Z={};block(Z,1,1,'Janeiro',1.0,[(None,'Projeção',1.0,None,2.0)])
day_=lambda a,b_,c_:float((DT.date(a,b_,c_)-DT.date(1899,12,30)).days)
LO={2:{1:'Beatriz Teste'},3:{1:'Valor emprestado',2:100.0},4:{1:'Valor pago',2:110.0},6:{1:'Data',2:day_(2025,2,10)},8:{1:'Data do pagamento',2:'Valor recebido'},9:{1:day_(2025,3,5),2:40.0},10:{1:day_(2025,4,5),2:70.0}}
BOOK={'2025':R,str(HOJE.year):N,'2098':Z,'Emprestimos':LO,'Anotações':{1:{1:'nada'}}}; GOOD=xl_(BOOK)
def upload(cl,ws,data,name='p.xlsx',**x):
    tk_=cl.csrf(f'index.php?r=importar&e={ws}'); bd='xxFRONTEIRAxx'; b_=b''
    for k,v in {'e':str(ws),'_csrf':tk_,**x}.items(): b_+=f'--{bd}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
    b_+=f'--{bd}\r\nContent-Disposition: form-data; name="file"; filename="{name}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode()+data+f'\r\n--{bd}--\r\n'.encode()
    h={'Host':'exemplo.test','X-Forwarded-Proto':'https','User-Agent':'teste','Cookie':'; '.join(f'{k}={v}' for k,v in cl.ck.items()),'Content-Type':'multipart/form-data; boundary='+bd}
    q=http.client.HTTPConnection('127.0.0.1',PORT,timeout=60);q.request('POST',B+'index.php?r=importar.enviar',b_,h);r_=q.getresponse();r_.read();cl.first=r_.status; return cl.get(f'index.php?r=importar&e={ws}')
ana.post('espaco.criar',{'name':'Histórico','kind':'casa'},'index.php'); iw=sql("select id from gf_workspaces where name='Histórico'")
dt='<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]>'; SH='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
def swap(part,txt):
    i=zipfile.ZipFile(io.BytesIO(GOOD));b_=io.BytesIO();o=zipfile.ZipFile(b_,'w',zipfile.ZIP_DEFLATED)
    for n_ in i.namelist(): o.writestr(n_,txt if n_==part else i.read(n_))
    o.close();return b_.getvalue()
S1='xl/worksheets/sheet1.xml'
for nome,data in[('arquivo vazio',b''),('texto renomeado',b'<?php phpinfo();'),('ZIP sem planilha',xl_({'a':{}}).replace(b'xl/workbook',b'xl/xorkbook')),('ZIP cortado',GOOD[:len(GOOD)//2]),('entidade externa',swap(S1,dt+SH+'<sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>&a;</t></is></c></row></sheetData></worksheet>')),('XML inflado',swap(S1,SH+' '*40_000_000+'</worksheet>')),('XML quebrado',swap(S1,'<a><b')),('sem meses',xl_({'2025':{1:{1:'oi'}}})),('fórmula sem resultado',swap(S1,zipfile.ZipFile(io.BytesIO(GOOD)).read(S1).replace(b'<v>1000.0</v>',b'')))]:
    upload(ana,iw,data); ok('importação recusa '+nome,'role="alert"' in ana.t and 'root:' not in ana.t and sql(f'select count(*) from gf_imports where workspace_id={iw}')=='0' and ana.st==200,(ana.first,c1(ana.t)[:300]))
upload(ana,iw,GOOD); t=c1(ana.t); pv=sql(f"select id from gf_imports where workspace_id={iw}")
ok('prévia abre e nada é gravado','Nada foi gravado' in t and sql(f'select count(*) from gf_entries where workspace_id={iw}')=='0',t); ok('prévia confere todos os meses','4 de 4' in t,t)
ok('prévia explica os problemas','3 linhas sem descrição' in t and 'Entra um ajuste de R$ 50,00' in t and 'janeiro de 2098' in t,t); ok('linha fora do saldo fica em dúvida e desmarcada','name="d20250201_0" value="1"' in ana.t and not re.search('d20250201_0"[^>]*checked',ana.t)); ok('HTML da planilha aparece como texto',XSS not in ana.t)
def formdata(t_):
    f_={}
    fm=t_.split('r=importar.gravar')[1].split('</form>')[0]
    for a_ in re.findall(r'<input ([^>]*)>',fm):
        q=dict(re.findall(r'(\w+)="([^"]*)"',a_))
        if q.get('type')!='checkbox': f_[q['name']]=html.unescape(q.get('value',''))
    for nm,op in re.findall(r'<select[^>]* name="(\w+)"[^>]*>(.*?)</select>',fm,re.S)+re.findall(r'<select name="(\w+)"[^>]*>(.*?)</select>',fm,re.S): f_[nm]=(re.search(r'value="([^"]*)" selected',op) or re.search(r'value="([^"]*)"',op)).group(1)
    return f_
fd=formdata(ana.t); fd['account']='Conta Histórica'; gv=lambda cl,**x:cl.post('importar.gravar',{**fd,**x},follow=True)
gv(ana,account=''); ok('prévia recusa conta sem nome e mantém as escolhas',ana.first==422 and 'nome da conta' in ana.t and sql(f'select count(*) from gf_accounts where workspace_id={iw}')=='0')
gv(ana,cv0='40'); ok('prévia recusa dia inválido',ana.first==422); gv(ana,recalc='1',d20250201_0='1'); ok('recalcular aplica as escolhas sem gravar',re.search('d20250201_0"[^>]*checked',ana.t) and sql(f'select count(*) from gf_accounts where workspace_id={iw}')=='0')
lb=next(k for k in fd if re.match(r'l[0-9a-f]{12}$',k)); gv(ana,**{lb:cat('Diversos')}); ok('não usa categoria de outro espaço',sql(f'select count(*) from gf_entries where workspace_id={iw}')=='0',ana.first)
xav.csrf('index.php?r=seguranca'); xav.post('importar.gravar',{**fd,'e':xw,'_csrf':xav.csrf()},follow=False); ok('não grava prévia de outro espaço',sql(f'select count(*) from gf_accounts where workspace_id in({iw})')=='0')
a_=ana.csrf(f'index.php?r=importar&e={iw}'); zs=[]
for _ in range(2): z=C();z.ck=dict(ana.ck);zs.append(z)
with ThreadPoolExecutor(2) as p: st=list(p.map(lambda z:z.req('POST','index.php?r=importar.gravar',{**fd,'_csrf':a_}).st,zs))
ok('clicar duas vezes importa uma vez só',sorted(st) in([303,303],[303,422]) and sql(f'select count(*) from gf_accounts where workspace_id={iw}')=='1',st)
ana.get(f'index.php?r=importar&e={iw}'); ok('depois de gravar, os saldos conferem','4 de 4 meses' in c1(ana.t),c1(ana.t)); ok('conteúdo da planilha não fica guardado','Padaria' not in sql('select data from gf_imports'))
m1=fig(ana,'2025-01',iw); ok('janeiro importado: salário entra, compras saem, previdência e ajuste não',m1[1:]==[100000,15000,74500],m1); ok('março fecha igual à planilha',fig(ana,'2025-03',iw)[3]==58000)
m1=fig(ana,MES,iw); ok('mês atual fica pendente e a previsão bate',m1[3]==41000 and sql(f"select paid from gf_entries where workspace_id={iw} and description='Luz'")=='0',m1)
ok('parcela que falta é criada no mês seguinte',sql(f"select concat(part,date_format(invoice_month,'%Y-%m')) from gf_entries where workspace_id={iw} and description='Sofá' order by part").split()==['1'+MES,'2'+addm(MES,1)]); ok('pagamento maior que as compras vira linha na fatura',D(f"select amount_cents from gf_entries where workspace_id={iw} and description like 'Diferença%'")==2000)
ok('empréstimo importado com juros no excedente',sql(f"select sum(amount_cents*if(type='emp_sai',1,-1)+interest_cents),sum(interest_cents),count(*),count(account_id) from gf_entries where workspace_id={iw} and loan_id is not null")=='0\t1000\t3\t1')
ok('investimentos importados',sql(f"select i.kind,i.name,sum(if(e.type='aplicacao',1,-1)*amount_cents) from gf_investments i join gf_entries e on e.investment_id=i.id where i.workspace_id={iw} group by 1,2 order by 2").split('\n')==['outro\tAplicações\t-1000','previdencia\tPrevidência Bia\t20000'])
ia=sql(f'select id from gf_accounts where workspace_id={iw}'); lanca(ana,'receita','Depois','1',HOJE.isoformat(),'c'+ia,cat('Salário',iw),ws=iw); D3=lambda:P(ana,'importar.desfazer',{'id':pv},iw,f'index.php?r=importar&e={iw}')
D3(); ok('desfazer avisa se há lançamentos novos na conta','criados 1 lançamentos' in ana.t and sql(f'select count(*) from gf_accounts where workspace_id={iw}')=='1',c1(ana.t)[:400])
le=sql("select id from gf_entries where description='Depois'"); P(ana,'lancamento.excluir',{'id':le,'version':1},iw); D3(); ok('desfazer apaga só o que veio da planilha','Importação desfeita' in ana.t and sql(f"select (select count(*) from gf_entries where workspace_id={iw}),(select count(*) from gf_accounts where workspace_id={iw}),(select count(*) from gf_cards where workspace_id={iw}),(select count(*) from gf_loans where workspace_id={iw}),(select count(*) from gf_investments where workspace_id={iw}),(select count(*) from gf_categories where workspace_id={iw})")=='0\t0\t0\t0\t0\t15',c1(ana.t)[:400])
ok('os outros espaços não mudaram',snap3().split('\n')[:5]==S0.split('\n')[:5] and D('select count(*) from gf_loans where workspace_id=1')==2)
upload(ana,iw,GOOD); ok('dá para importar de novo depois de desfazer','4 de 4' in c1(ana.t)); P(ana,'importar.cancelar',{},iw,f'index.php?r=importar&e={iw}'); ok('descartar apaga a prévia','descartada' in ana.t and sql(f"select count(*) from gf_imports where status='previa'")=='0')
unlock()
# ---------- etapa 4: contas fixas com data, filtros do mês, relatórios, IRPF e backup
unlock()
fxd=lambda f_:sql(f"select concat(recurring_month,' ',date,' ',amount_cents,' ',paid) from gf_entries where recurring_id={f_} and deleted_at is null order by recurring_month").split('\n')
P(edu,'fixa.salvar',{'type':'despesa','description':'Plano','amount':'100','day':'10','where':'c'+a1,'category':cat('Saúde'),'start':addm(MES,-3)}); f4=sql("select id from gf_recurring where description='Plano'"); edu.get(f'index.php?r=mes&e=1&mes={addm(MES,4)}')
pg=sql(f"select id from gf_entries where recurring_id={f4} and recurring_month='{addm(MES,-2)}-01'"); P(edu,'lancamento.pagar',{'id':pg,'version':1})
me=sql(f"select id from gf_entries where recurring_id={f4} and recurring_month='{addm(MES,1)}-01'"); P(edu,'lancamento.salvar',{'id':me,'version':1,'type':'despesa','description':'Plano','amount':'77','date':f'{addm(MES,1)}-11','where':'c'+a1,'category':cat('Saúde')},page=f'index.php?r=lancamento&e=1&id={me}')
fsv=lambda cl,de,**x:P(cl,'fixa.salvar',{'id':f4,'version':sql(f'select version from gf_recurring where id={f4}'),'description':'Plano','amount':'120','day':'25','where':'c'+a1,'category':cat('Saúde'),'from_date':de,**x})
b0=fxd(f4); fsv(edu,addm(MES,-2)+'-01'); r=fxd(f4)
esp=[f'{addm(MES,-3)}-01 {addm(MES,-3)}-10 10000 0',b0[1],f'{addm(MES,-1)}-01 {addm(MES,-1)}-25 12000 0',f'{MES}-01 {MES}-25 12000 0',f'{addm(MES,1)}-01 {addm(MES,1)}-11 7700 0']+[f'{addm(MES,k)}-01 {addm(MES,k)}-25 12000 0' for k in(2,3,4)]
ok('conta fixa: valor e vencimento mudam da data em diante; anteriores, pagos e editados ficam',r==esp,(r,esp)); ok('conta fixa: aviso diz quantos mudaram e quantos ficaram','5 lançamentos já criados mudaram' in edu.t and '2 ficaram como estavam' in edu.t,edu.t)
fsv(edu,addm(MES,7)+'-01',amount='150'); edu.get(f'index.php?r=mes&e=1&mes={addm(MES,8)}'); r=[x.split() for x in fxd(f4)]; ok('mudança futura não altera os meses antes dela',[x[2] for x in r[5:]]==['12000']*5+['15000']*2,r)
n0=fxd(f4); fsv(edu,'2098-01-01'); ok('recusa mudança para daqui a mais de um ano','até 1 ano' in edu.t and fxd(f4)==n0); fsv(edu,''); ok('recusa mudança sem data',fxd(f4)==n0)
ks=sql("select id from gf_recurring where description='Streaming'"); P(edu,'fixa.salvar',{'id':ks,'version':sql(f'select version from gf_recurring where id={ks}'),'description':'Streaming','amount':'50','day':'5','where':'k'+k1,'category':cat('Entretenimento'),'from_date':'2025-01-01'}); ok('conta fixa no cartão também muda',set(sql(f"select distinct amount_cents from gf_entries where recurring_id={ks} and deleted_at is null").split())=={'5000'})
# filtros da tela do mês
def lab(cl,m,q=''): cl.get(f'index.php?r=mes&e=1&mes={m}{q}'); return {html.unescape(k):int(re.sub(r'\D','',v))*(-1 if '-' in v else 1) for k,v in re.findall(r'<dt>([^<]+)</dt><dd[^>]*>([^<]+)',cl.t)}
for m_ in('2025-03','2025-05',MES,addm(MES,1)):
    todo=lab(ana,m_); pa,pb=lab(ana,m_,'&conta='+a1),lab(ana,m_,'&conta='+a2); kf='Saldo no fim do mês' if m_<MES else 'Previsto para o fim do mês'
    ab=0 if m_<MES else D(f"select sum(v) from (select greatest(0,sum(if(type='despesa',1,-1)*amount_cents)) v from gf_entries where workspace_id=1 and card_id is not null and deleted_at is null and invoice_month<='{m_}-01' group by card_id,invoice_month) x")
    ok(f'{m_}: cada conta tem o próprio saldo e a soma dá o total',pa[kf]!=pb[kf] and pa[kf]+pb[kf]-ab==todo[kf],(pa,pb,todo,ab))
    ok(f'{m_}: as linhas da conta fecham com o saldo dela',all(x['Saldo no início']+x['Entradas']-x['Saídas']+x.get('Transferências, faturas e outros',0)==x[kf] for x in(pa,pb)),(pa,pb))
x=lab(ana,'2025-05','&categoria='+cat('Habitação')); ok('filtro de categoria mostra só os valores dela',x=={'Entradas':0,'Saídas':33334,'Entradas menos saídas':-33334},x)
# relatórios
def rep(cl,ws=1,r='relatorios',**q): cl.req('GET','index.php?'+U.urlencode({'r':r,'e':ws,**q})); return cl
def rv(t): return {html.unescape(k):v for k,v in re.findall(r'<dt>([^<]+)</dt><dd[^>]*>([^<]+)',t)}
cent=lambda v:int(re.sub(r'\D','',v))*(-1 if '-' in v else 1)
for m_ in('2025-03','2025-05','2025-06',MES):
    f=lab(ana,m_); g=rv(rep(lia,mes=m_).t); ok(f'relatório de {m_} bate com a tela do mês',cent(g['Receitas'])==f['Entradas'] and cent(g['Despesas'])==f['Saídas'],(f,g))
lin=lambda cl:re.findall(r'r=lancamento&amp;[^>]+>([^<]+)</a>',cl.t.split('Lançamentos</h2>')[-1]); AN=dict(periodo='datas',de='2025-01-01',ate='2025-12-31')
ok('texto da descrição',set(lin(rep(edu,**AN,texto='geLAdeira')))=={'Geladeira','Geladeira nova'} and len(lin(edu))==3); ok('texto ignora acento',set(lin(rep(edu,**AN,texto='salario')))=={'Salário'}); ok('curinga do banco não vale no texto',lin(rep(edu,**AN,texto='%'))==[] and lin(rep(edu,**AN,texto='_'))==[])
ok('categoria, tipo, cartão e texto combinados',lin(rep(edu,**AN,texto='gela',categoria=cat('Habitação'),tipo='despesa',where='k'+k1))==['Geladeira nova']*2+['Geladeira'] and lin(rep(edu,**AN,texto='gela',tipo='receita'))==[] and lin(rep(edu,**AN,texto='gela',where='c'+a1))==[])
g=rv(rep(edu,**AN,tipo='receita').t); ok('só receitas esconde despesas','Receitas' in g and 'Despesas' not in g,g)
ok('período pela data da compra',len(lin(rep(edu,periodo='datas',de='2025-05-02',ate='2025-05-02',cartao='compra',texto='Geladeira')))==3 and lin(rep(edu,periodo='datas',de='2025-05-02',ate='2025-05-02',texto='Geladeira'))==[])
for nome,q in[('mês inválido',{'mes':'2025-13'}),('datas trocadas',{**AN,'de':'2026-01-01'}),('data vazia',{'periodo':'datas'}),('SQL no texto',{'texto':"' OR 1=1 -- "}),('SQL no filtro',{'where':"c1 OR 1=1",'categoria':'1 OR 1=1','tipo':"x'",'cartao':"'"}),('página enorme',{'pagina':'9999999999'})]: ok('relatório aguenta '+nome,rep(edu,**q).st==200,edu.st)
rep(edu,**AN,texto='<script>alert(1)</script>'); ok('texto do filtro não vira HTML','<script>alert' not in edu.t); ok('filtro com cadastro alheio não traz nada',lin(rep(edu,**AN,where='c'+xa))==[] and lin(rep(edu,**AN,categoria=xc))==[] and 'Venda secreta' not in rep(edu,**AN).t)
lanca(edu,'despesa','=HYPERLINK("http://x";"y")','12,34','2025-08-05','c'+a1,cat('Diversos')); lanca(edu,'receita','Devolução; "loja"','5','2025-08-06','k'+k1,cat('Reembolsos'),invoice='2025-08')
import csv
rep(edu,r='relatorios.csv',periodo='datas',de='2025-08-01',ate='2025-08-31'); L_=list(csv.reader(io.StringIO(edu.t.lstrip('\ufeff')),delimiter=';')); ok('CSV abre com aspas, ponto e vírgula e sem fórmula',edu.h['Content-Type'].startswith('text/csv') and 'attachment' in edu.h['Content-Disposition'] and [x[2] for x in L_[1:]]==["'=HYPERLINK(\"http://x\";\"y\")",'Devolução; "loja"'] and [x[8] for x in L_[1:]]==['-12,34','5,00'],L_)
rep(edu,r='relatorios.csv',**AN); L_=list(csv.reader(io.StringIO(edu.t.lstrip('\ufeff')),delimiter=';'))[1:]; g=rv(rep(edu,**AN).t); ok('CSV soma igual ao relatório',sum(int(x[8].replace(',','')) for x in L_)==cent(g['Receitas menos despesas']) and len(L_)==int(g['Lançamentos']),g)
def raw(cl,path,form=None):
    q=http.client.HTTPConnection('127.0.0.1',PORT,timeout=60);h={'Host':'exemplo.test','X-Forwarded-Proto':'https','User-Agent':'teste','Cookie':'; '.join(f'{k}={v}' for k,v in cl.ck.items()),'Content-Type':'application/x-www-form-urlencoded'}
    q.request('POST' if form else 'GET',B+'index.php?r='+path,U.urlencode(form) if form else None,h);r_=q.getresponse();return r_.status,r_.headers,r_.read()
st,h,b_=raw(edu,'relatorios.pdf&e=1&'+U.urlencode(AN)); ok('PDF do relatório',st==200 and h['Content-Type']=='application/pdf' and b_[:5]==b'%PDF-' and b_.rstrip()[-5:]==b'%%EOF',(st,b_[:200]))
rep(ana,r='irpf',ano=2025); t=c1(ana.t); ok('IRPF: receitas do ano pago',re.search(r'Salário Salário 1 R\$ 3\.000,00',t),t); ok('IRPF: saldo da conta em 31/12',re.search(r'Conta Banco A R\$',t),t)
sa=D(f"select 100010+sum(case when to_account_id={a1} then amount_cents when type in('receita','emp_entra','resgate','ajuste_entra') then amount_cents else -amount_cents end) from gf_entries where deleted_at is null and paid=1 and date<='2025-12-31' and (account_id={a1} or to_account_id={a1})")
ok('IRPF: valor confere com o banco',cent(re.search(r'Conta Banco A R\$ [\d.,-]+ R\$ ([\d.,-]+)',t).group(1))==sa,(sa,t[:600])); ok('IRPF: dívida separada dos bens',re.search(r'Dívidas .*Banco Teste R\$ 0,00 R\$ 500,00',t),t)
st,h,b_=raw(ana,'irpf.pdf&e=1&ano=2025'); ok('PDF do IRPF',st==200 and b_[:5]==b'%PDF-')
autor=lambda b:(len(re.findall(rb'/Type /Page\b',b)),sum(zlib.decompress(x).count('(Desenvolvido por Lucas José Bernardi)'.encode('cp1252')) for x in re.findall(rb'/FlateDecode[^>]*>>\s*stream\n(.*?)\nendstream',b,re.S)),b.count(b'(https://carreira.bernardi.inf.br/)'))
for nome,q in(('relatório','relatorios.pdf&e=1&periodo=datas&de=2025-01-01&ate=2025-12-31'),('IRPF','irpf.pdf&e=1&ano=2025')): a_=autor(raw(ana,q)[2]); ok('autoria e link em todas as páginas do PDF: '+nome,a_[0]>0 and len(set(a_))==1,a_)
for r_ in('relatorios','relatorios.csv','relatorios.pdf','irpf','irpf.pdf','backup'): rep(xav,r=r_); ok(f'estranho não abre {r_}',xav.st==404)
for cl,who in((edu,'editor'),(lia,'leitor')):
    rep(cl,r='backup'); s1=cl.st; cl.csrf('index.php?r=seguranca'); cl.post('backup.baixar',{'e':1},follow=False); ok(f'{who} não faz backup',(s1,cl.st)==(403,403))
xav.csrf('index.php?r=seguranca'); xav.post('backup.baixar',{'e':1},follow=False); ok('estranho não faz backup',xav.st==404); st,h,b_=raw(ana,'backup.baixar',{'e':1}); ok('backup exige o token do formulário',st in(400,403,419) and b'GERENCIADOR' not in b_[:40],st)
# backup e restauração
SB='pato manco nada bem'; mk=lambda **x:raw(ana,'backup.baixar',{'e':1,'current':PW[A],'_csrf':ana.csrf('index.php?r=backup&e=1'),**x})
st,h,b_=mk(secret='curta',secret2='curta'); ok('backup recusa senha curta',st==303); st,h,ENC=mk(secret=SB,secret2=SB); st2,h,OPEN=mk(); ok('baixa backup com e sem senha',st==st2==200 and ENC.startswith(b'GERENCIADOR') and len(OPEN)>500,(st,st2))
import gzip
PL=json.loads(gzip.decompress(OPEN.split(b'\n',1)[1])); ok('backup não leva senhas, segredos nem outros espaços',not any(z in json.dumps(PL,ensure_ascii=False) for z in('password','totp','Venda secreta','Segredo','$2y$')) and b'Mercado' not in ENC)
def rest(cl,data,secret='',**x):
    x={'phrase':'restaurar backup','current':PW[next(k for k,v in{A:ana,E:edu,L:lia,X:xav}.items() if v is cl)],**x}; tk_=cl.csrf('index.php?r=restaurar&arquivo=1'); bd='xxFRxx'; z=b''.join(f'--{bd}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k,v in(('_csrf',tk_),('secret',secret),*x.items()))+f'--{bd}\r\nContent-Disposition: form-data; name="file"; filename="b.gfbackup"\r\n\r\n'.encode()+data+f'\r\n--{bd}--\r\n'.encode()
    q=http.client.HTTPConnection('127.0.0.1',PORT,timeout=60);q.request('POST',B+'index.php?r=backup.restaurar',z,{'Host':'exemplo.test','X-Forwarded-Proto':'https','User-Agent':'teste','Cookie':'; '.join(f'{k}={v}' for k,v in cl.ck.items()),'Content-Type':'multipart/form-data; boundary='+bd});r_=q.getresponse();r_.read();cl.first=r_.status
    loc=r_.headers['Location'] or ''; cl.get(loc); return re.search(r'r=mes&e=(\d+)',loc)
S0=snap3(); NW=lambda:D('select count(*) from gf_workspaces'); n0=NW()
def forge(fn): d_=json.loads(json.dumps(PL)); fn(d_); return OPEN.split(b'\n',1)[0]+b'\n'+gzip.compress(json.dumps(d_).encode())
E0=lambda d_:d_['tables']['gf_entries'][0]
unlock()
for nome,dt_,sc in[('senha errada',ENC,'errada errada'),('sem a senha',ENC,''),('arquivo alterado',ENC[:-1]+bytes([ENC[-1]^1]),SB),('cortado',OPEN[:-50],''),('lixo',b'oi',''),('gzip gigante',OPEN.split(b'\n',1)[0]+b'\n'+gzip.compress(b' '*70_000_000),'')]:
    ok('restauração recusa '+nome,rest(ana,dt_,sc) is None and snap3()==S0 and NW()==n0 and ana.st==200 and 'role="alert"' in ana.t,(ana.first,c1(ana.t)[:300]))
unlock()
for nome,fn in[('conta de outro espaço',lambda d_:E0(d_).update(account_id=int(xa)+900)),('tipo inventado',lambda d_:E0(d_).update(type='x')),('valor negativo',lambda d_:E0(d_).update(amount_cents=-5)),('valor em lista',lambda d_:E0(d_).update(description=['a'])),('data absurda',lambda d_:E0(d_).update(date='1000-01-01')),('coluna a menos',lambda d_:E0(d_).pop('paid')),('linha apagada',lambda d_:d_['tables']['gf_entries'].pop()),('texto longo',lambda d_:E0(d_).update(description='x'*500)),('tabela a menos',lambda d_:d_['tables'].pop('gf_cards'))]:
    ok('restauração recusa '+nome,rest(ana,forge(fn)) is None and snap3()==S0 and NW()==n0 and ana.st==200,(ana.first,c1(ana.t)[:300]))
H1=lambda:sql(f'select md5(group_concat(id,description,amount_cents,version order by id separator 0x7c)) from gf_entries where workspace_id<={xw}'); H0=H1(); unlock(); m=rest(ana,ENC,SB); ok('restaura com a senha em um espaço novo',m and NW()==n0+1 and 'restaurado e conferido' in ana.t,c1(ana.t)[:400]); rw=m.group(1)
ok('restaurar não muda os outros espaços',H0==H1())
for m_ in('2025-03','2025-05',MES,addm(MES,2)): ok(f'espaço restaurado tem o mesmo {m_}',fig(ana,m_,1)==fig(ana,m_,rw))
ana.get('index.php?r=emprestimos&e=1'); z1=re.findall(r'R\$ [\d.,]+',ana.t); ana.get('index.php?r=emprestimos&e='+rw); ok('empréstimos restaurados iguais',z1==re.findall(r'R\$ [\d.,]+',ana.t)!=[]); ana.get('index.php?r=investimentos&e='+rw); ok('investimentos restaurados','1.200,00' in ana.t)
ok('só quem restaurou entra no espaço novo',sql(f'select count(*) from gf_members where workspace_id={rw}')=='0' and ana.req('GET',f'index.php?r=mes&e={rw}').st==200); edu.req('GET',f'index.php?r=mes&e={rw}'); ok('editor do original não entra no restaurado',edu.st==404)
m=rest(xav,forge(lambda d_:None)); ok('quem não divide espaço não descobre pessoas pelo e-mail',m and sql(f'select count(*) from gf_entries where workspace_id={m.group(1)} and person_id is not null')=='0')
rest(ana,forge(lambda d_:(d_.update(name='<img src=x>'),E0(d_).update(description='<img src=y>')))); ana.get('index.php'); ok('nome vindo do backup aparece como texto','<img src=x' not in ana.t and '&lt;img src=x' in ana.t)
sql("update gf_entries set created_at=created_at - interval 40 day where workspace_id=1; update gf_audit set created_at=created_at - interval 40 day where action like 'backup.%'; update gf_workspaces set backup_every='nao',backup_at=null where id=1"); ana.get('index.php?r=mes&e=1'); t1='não tem backup' in ana.t; edu.get('index.php?r=mes&e=1'); ok('lembrete de backup só para administrador',t1 and 'não tem backup' not in edu.t); sql("update gf_audit set created_at=created_at + interval 40 day where action like 'backup.%'")
unlock()
# ---------- duração da sessão e fechamento da aba
P=lambda k:k*32
sql(f"update gf_users set admin=1 where id={uid[L]}")  # estas regras valem para quem administra o sistema
def tab(cl,what,p,tok=None): return cl.req('POST','index.php?r=pagina.'+what,{'_csrf':cl.csrf() if tok is None else tok,'pagina':p})
def ago(sec,cl): sql(f"update gf_session_pages set closed_at=closed_at-interval {sec} second where session_id='{hashlib.sha256(cl.ck['gf_sessao'].encode()).hexdigest()}'")
def alive(cl): z=C();z.ck=dict(cl.ck);return z.get('index.php?r=inicio',False).st==200
s1=full(L); s1.get('index.php?r=inicio'); T1=s1.csrf(); H1=hashlib.sha256(s1.ck['gf_sessao'].encode()).hexdigest()
ok('sessão vale 8 horas desde o login',sql(f"select timestampdiff(second,created_at,expires_at) from gf_sessions where id_hash='{H1}'")=='28800')
sql(f"update gf_sessions set created_at=created_at-interval 7 hour,seen_at=seen_at-interval 7 hour,expires_at=expires_at-interval 7 hour where id_hash='{H1}'"); ok('7 horas sem uso não desconecta',alive(s1))
ok('usar o sistema não estica o prazo',sql(f"select timestampdiff(second,created_at,expires_at) from gf_sessions where id_hash='{H1}'")=='28800')
sql(f"update gf_sessions set created_at=created_at-interval 61 minute,seen_at=utc_timestamp(),expires_at=expires_at-interval 61 minute where id_hash='{H1}'"); ok('depois de 8 horas pede login',not alive(s1))
s1=full(L); s1.get('index.php?r=inicio'); T1=s1.csrf(); H1=hashlib.sha256(s1.ck['gf_sessao'].encode()).hexdigest()
left=lambda:int(sql(f"select timestampdiff(second,utc_timestamp(),expires_at) from gf_sessions where id_hash='{H1}'") or -1)  # a limpeza sorteada pode já ter apagado a sessão vencida
setleft=lambda x:sql(f"update gf_sessions set expires_at=utc_timestamp()+interval {x} second where id_hash='{H1}'")
rn=lambda tok=None:s1.req('POST','index.php?r=sessao.renovar',{'_csrf':T1 if tok is None else tok})
ok('página informa o tempo restante',28700<int(re.search(r'data-resta="(\d+)"',s1.t).group(1))<=28800 and 'id="fim-sessao"' in s1.t and 'fim-sessao' not in C().get().t)
rn();ok('longe do fim, renovar não muda o prazo',s1.st==200 and 28700<left()<=28800,(s1.st,left()))
setleft(300);rn('x');ok('renovar exige o código do formulário',s1.st==403 and left()<=300)
ok('renovar só por POST',s1.req('GET','index.php?r=sessao.renovar').st==405 and left()<=300)
rn();ok('renovar soma 2 horas ao fim atual',s1.st==200 and 7480<=json.loads(s1.t)['resta']<=7500 and 7480<=left()<=7500,(s1.t,left()))
def two(_): z=C();z.ck=dict(s1.ck);return z.req('POST','index.php?r=sessao.renovar',{'_csrf':T1}).st
for k in range(3):
    setleft(300)
    with ThreadPoolExecutor(8) as p: r=list(p.map(two,range(8)))
    ok(f'renovação {k+2}: 8 pedidos ao mesmo tempo somam 2 horas uma vez só',set(r)=={200} and 7480<=left()<=7500,(r,left()))
sql(f"update gf_sessions set seen_at=seen_at-interval 1 hour where id_hash='{H1}'");s1.get('index.php?r=inicio');ok('usar o sistema não desfaz a renovação',7470<=left()<=7500,left())
ok('consulta do tempo exige login',json.loads(s1.req('GET','index.php?r=sessao.tempo').t)['resta']>7400 and C().req('GET','index.php?r=sessao.tempo').st==303)
setleft(-1);rn();ok('sessão terminada não pode ser renovada',s1.st==403 and left()<0)
s1=full(L); s1.get('index.php?r=inicio'); T1=s1.csrf()
ok('página carrega o aviso de aba','data-aba="'+T1+'"' in s1.t and 'data-aba=""' in C().get().t)
ok('página de erro também mantém a sessão','data-aba="'+T1+'"' in s1.get('index.php?r=naoexiste').t)
ok('aviso exige o código do formulário',tab(s1,'fechar',P('a'),'x').st==403 and tab(C(),'abrir',P('a'),'').st==403)
ok('aviso com código inválido é recusado',tab(s1,'abrir',"a' or 1=1",T1).st==400 and tab(s1,'abrir','a'*33,T1).st==400)
ok('registra a página',tab(s1,'abrir',P('a'),T1).st==204 and tab(s1,'abrir',P('b'),T1).st==204)
tab(s1,'fechar',P('a'),T1);ago(60,s1);ok('com duas abas, fechar uma mantém a sessão',alive(s1))
tab(s1,'fechar',P('b'),T1);ok('trocar de página não desconecta',alive(s1));tab(s1,'abrir',P('c'),T1);ago(60,s1);ok('página nova segura a sessão',alive(s1))
tab(s1,'fechar',P('d'),T1);tab(s1,'abrir',P('d'),T1);tab(s1,'fechar',P('c'),T1);ago(60,s1)
ok('avisos fora de ordem não prendem a sessão; última aba fechada desconecta',not alive(s1))
ok('sessão encerrada não volta com novo aviso',tab(s1,'abrir',P('e'),T1).st==403 and not alive(s1))
sql(f"update gf_users set admin=0 where id={uid[L]}"); unlock()
# ---------- painel de administração
AD='index.php?r=administracao'; ok('quem instalou administra o sistema',sql('select id from gf_users where admin=1')==str(uid[A])); full_=lambda em:(unlock(),full(em))[1]
ana.get(AD); ok('painel abre para quem instalou','Sessão dos usuários' in ana.t and AD.replace('&','&amp;') in ana.t)
for who,cl in(('editor',edu),('leitor',lia),('administrador de outro espaço',xav)):
    cl.get('index.php?r=inicio'); tk_=cl.csrf(); ok(f'{who} não vê o painel','administracao' not in cl.t and cl.req('GET',AD).st==404)
    for rt,f in(('sessao',{'tempo':'9','unidade':'dias'}),('backups',{'guardar':'1'}),('backup-agora',{}),('encerrar',{'user':uid[A]})): ok(f'{who} não pode administracao.{rt}',cl.req('POST','index.php?r=administracao.'+rt,{**f,'_csrf':tk_}).st==404)
ok('painel exige o código do formulário',ana.req('POST','index.php?r=administracao.sessao',{'tempo':'9','unidade':'dias','_csrf':'x'}).st==403 and sql('select count(*) from gf_settings where k not like "carimbo%"')=='0')
H=lambda cl:hashlib.sha256(cl.ck['gf_sessao'].encode()).hexdigest(); ttl=lambda cl:int(sql(f"select timestampdiff(second,created_at,expires_at) from gf_sessions where id_hash='{H(cl)}'")); age=lambda cl:re.search(r'expires=([^;]+)',next((x for x in cl.set if 'gf_sessao' in x),''),re.I)
u1=login1(L); fresh(L); u1.post('codigo.enviar',{'code':totp(SEC[L])},follow=False); ck_=age(u1); u1.get('index.php?r=inicio')
ok('usuário: 8 horas de padrão, sem sair ao fechar',ttl(u1)==28800 and 'data-fica' in u1.t and ck_,(ttl(u1),u1.set)); ok('administrador continua com a regra de fechar','data-fica' not in ana.get(AD).t)
tk_=u1.csrf(); tab(u1,'abrir',P('a'),tk_); tab(u1,'fechar',P('a'),tk_); ago(3600,u1); ok('usuário continua conectado depois de fechar tudo',alive(u1))
for bad in({'tempo':'43','unidade':'dias'},{'tempo':'1009','unidade':'horas'},{'tempo':'0','unidade':'dias'},{'tempo':'-1','unidade':'horas'},{'tempo':'x','unidade':'dias'},{}): ana.post('administracao.sessao',bad,AD); ok(f'recusa duração {bad}','1 hora a 42 dias' in ana.t and sql('select count(*) from gf_settings where k not like "carimbo%"')=='0')
ana.post('administracao.sessao',{'tempo':'42','unidade':'dias'},AD); ok('aceita 42 dias','Duração da sessão salva' in ana.t and ttl(u1)==28800); u2=full_(L); ok('novo login do usuário vale 42 dias',ttl(u2)==42*86400,ttl(u2))
sql(f"update gf_sessions set created_at=created_at-interval 41 day,seen_at=seen_at-interval 41 day,expires_at=expires_at-interval 41 day where id_hash='{H(u2)}'"); ok('41 dias depois ainda está conectado',alive(u2))
a2=full_(A); ok('administrador continua com 8 horas',ttl(a2)==28800 and sql(f"select stays from gf_sessions where id_hash='{H(a2)}'")=='0')
ana.post('administracao.sessao',{'tempo':'10','unidade':'dias'},AD); ok('prazo menor derruba quem passou dele',not alive(u2) and alive(u1)); u2=full_(L)
u2.get('index.php?r=inicio'); sql(f"update gf_sessions set expires_at=utc_timestamp()+interval 300 second where id_hash='{H(u2)}'"); u2.post('sessao.renovar',{},follow=False); ok('renovar estica também o cookie do usuário',7480<=json.loads(u2.t)['resta']<=7500 and age(u2),u2.set)
ana.post('administracao.encerrar',{'user':uid[L]},AD); ok('administrador encerra os acessos de um usuário','foram encerrados' in ana.t and not alive(u1) and not alive(u2) and alive(ana)); lia=full_(L)
# ---------- backup automático
SB=ROOT+'app/storage/backups/'; files=lambda w:[f for f in sh(PHP,'ls',SB).stdout.split() if f.startswith(f'espaco-{w}-')]; nb=lambda w:int(sql(f'select count(*) from gf_backups where workspace_id={w}'))
ok('padrão é semanal, e o primeiro acesso já faz',sql("select column_default from information_schema.columns where table_name='gf_workspaces' and column_name='backup_every'").strip("'")=='semana' and nb(xw)<=1)
c=C().req('GET','index.php?r=tarefas'); d=C().req('GET','index.php?r=tarefas&chave='+'0'*40); ok('agendamento exige a chave',c.st==404 and d.st==404)
ana.get(AD); url=html.unescape(re.search(r'<code id="cron"[^>]*>(.*?)</code>',ana.t).group(1)); KG=re.search(r'-H "X-Chave: (\w{40})" "https://exemplo\.test/financeiro/index\.php\?r=tarefas"$',url).group(1); CR='index.php?r=tarefas&chave='+KG; ok('painel mostra o comando do agendamento, sem a chave no endereço','chave=' not in url and 'ainda não rodou' in ana.t,url)
ok('agendamento aceita a chave no cabeçalho e recusa a errada',C().req('GET','index.php?r=tarefas',hdr={'X-Chave':'0'*40}).st==404 and C().req('GET',CR,hdr={'X-Chave':'0'*40}).st==404); ana.get(AD)
sql("delete from gf_backups; update gf_workspaces set backup_every='nao',backup_at=null,backup_tried_at=null"); c=C().req('GET',CR); ok('desligado não faz nada',c.st==200 and c.t=='' and sql('select count(*) from gf_backups')=='0'); ana.get(AD); ok('painel mostra que o agendamento rodou','Última execução do agendamento' in ana.t)
def every(w,k): ana.post('administracao.backups',{'guardar':'3','current':PW[A]},AD); return ana.post('organizacao.backups',{'o':1,f'cada[{w}]':k},'index.php?r=organizacao&o=1')
ok('salva a frequência do espaço','Backup automático salvo' in every(1,'dia').t and sql('select backup_every from gf_workspaces where id=1')=='dia' and sql("select count(*) from gf_audit where workspace_id=1 and action='backup.frequencia'")=='1')
ok('recusa frequência fora da lista','frequências da lista' in every(1,'hora').t and sql('select backup_every from gf_workspaces where id=1')=='dia')
for g in('0','61','x'): ana.post('administracao.backups',{'guardar':g},AD); ok('recusa guardar '+g,'de 1 a 60' in ana.t)
C().req('GET',CR); time.sleep(.5); ok('backup diário é feito uma vez',nb(1)==1 and (C().req('GET',CR),nb(1))[1]==1,nb(1))
def due(w,k,days,exp):
    sql(f"update gf_workspaces set backup_every='{k}',backup_tried_at=null,backup_at=convert_tz(concat(date(convert_tz(utc_timestamp(),'+00:00','-03:00'))-interval {days} day,' 23:30:00'),'-03:00','+00:00') where id={w}"); n0=sql(f'select max(id) from gf_backups where workspace_id={w}'); C().req('GET',CR); time.sleep(.2)
    ok(f'{k}: {days} dias depois {"faz" if exp else "não faz"}',(sql(f'select max(id) from gf_backups where workspace_id={w}')!=n0)==exp)
due(1,'dia',1,True); due(1,'semana',6,False); due(1,'semana',7,True); due(1,'mes',0,False); due(1,'mes',32,True)
ok('guarda só o limite e apaga o arquivo antigo',nb(1)==3 and len([f for f in files(1)])>=3 and all(sh(PHP,'ls',SB+f).returncode==0 for f in sql('select file from gf_backups where workspace_id=1').split()),(nb(1),files(1)))
f1=sql('select file from gf_backups where workspace_id=1 order by id desc limit 1'); ok('nome sorteado e arquivo privado',re.fullmatch(r'espaco-1-[\d-]{15}-[0-9a-f]{32}\.gfbackup',f1) and sh(PHP,'stat','-c','%a',SB+f1).stdout.strip()=='600',f1)
if KIND=='apache': c=C().req('GET','app/storage/backups/'+f1); ok('arquivo de backup não abre pela web',c.st in(403,404) and 'GERENCIADOR' not in c.t,c.st)
sql("update gf_workspaces set backup_every='dia',backup_at=null,backup_tried_at=null where id=1"); n0=sql('select max(id) from gf_backups'); time.sleep(.2)
with ThreadPoolExecutor(8) as p: list(p.map(lambda _:C().req('GET',CR).st,range(8)))
time.sleep(1); ok('execuções ao mesmo tempo não repetem o backup',sql(f'select count(*) from gf_backups where id>{n0} and workspace_id=1')=='1')
sql("update gf_workspaces set backup_at=null,backup_tried_at=null where id=1"); n0=sql('select max(id) from gf_backups'); ana.get('index.php?r=mes&e=1'); time.sleep(1.5); ok('sem agendamento, um acesso faz o backup vencido',ana.st==200 and sql(f'select count(*) from gf_backups where id>{n0} and workspace_id=1')=='1')
BK='index.php?r=backup&e=1'; ana.get(BK); bid=sql('select max(id) from gf_backups where workspace_id=1'); ok('espaço lista os automáticos','Backups automáticos' in ana.t and ana.t.count('r=backup.guardado')==3 and 'Todo dia' in ana.t)
b1=ana.post('backup.guardado',{'e':'1','id':bid},BK,follow=False); ok('baixar o automático pede a senha','name="current"' in b1.t and 'GERENCIADOR' not in b1.t); b1=ana.post('backup.guardado',{'e':'1','id':bid,'current':'errada'},BK,follow=False); ok('senha errada não baixa o automático',b1.st==422 and 'GERENCIADOR' not in b1.t); b1=ana.post('backup.guardado',{'e':'1','id':bid,'current':PW[A]},BK,follow=False); ok('baixa o automático','attachment' in (b1.h['Content-Disposition'] or '') and b1.t.startswith('GERENCIADOR-FINANCEIRO-BACKUP'))
other=sql(f"select max(id) from gf_backups"); ana.csrf(BK); ana.req('POST','index.php?r=backup.guardado',{'e':rw,'id':bid,'_csrf':ana.csrf()}); ok('backup de um espaço não sai por outro',ana.st==404)
for who,cl in(('editor',edu),('leitor',lia)): cl.get('index.php?r=inicio'); ok(f'{who} não baixa nem restaura automático',{cl.req('POST','index.php?r='+x,{'e':'1','id':bid,'_csrf':tk_}).st for tk_ in[cl.csrf()] for x in('backup.guardado','backup.restaurar')}=={403,404})
xav.get('index.php?r=inicio'); ok('quem não é do espaço não alcança o backup',xav.req('POST','index.php?r=backup.guardado',{'e':'1','id':bid,'_csrf':xav.csrf()}).st==404)
RP=f'index.php?r=restaurar&e=1&id={bid}'; RS=lambda cl,**x:cl.post('backup.restaurar',{'e':'1','id':bid,'current':PW[A],'phrase':'restaurar backup',**x},RP)
unlock(); ana.get('index.php?r=restaurar'); lista=re.findall(r'r=restaurar&(?:amp;)?e=(\d+)&(?:amp;)?id=(\d+)',ana.t); meus=sql('select id from gf_workspaces where org_id=1').split()
ok('restaurar lista os backups do servidor',('1',bid) in lista and {w_ for w_,_ in lista}<=set(meus) and ' KB' in ana.t,lista)
for who,cl in(('editor',edu),('leitor',lia),('estranho',xav)): cl.get('index.php?r=restaurar'); ok(f'{who} não vê os backups alheios',cl.st==(200 if cl is xav else 404) and 'e=1&' not in cl.t.split('<main')[1].split('</main>')[0]); cl.req('GET',RP); ok(f'{who} não abre a confirmação de backup alheio',cl.st==404)
ana.get(RP); ok('confirmação mostra o backup escolhido e pede senha e frase',all(z in ana.t for z in('name="current"','name="phrase"','restaurar backup')) and 'name="file"' not in ana.t)
nws=lambda:int(sql('select count(*) from gf_workspaces')); q0=nws()
for nome,x in(('sem a frase',{'phrase':''}),('com a frase errada',{'phrase':'restaurar'}),('sem a senha',{'current':''}),('com a senha errada',{'current':'errada'})): RS(ana,**x); ok('não restaura '+nome,nws()==q0 and 'role="alert"' in ana.t and 'name="phrase"' in ana.t,c1(ana.t)[:300])
ok('arquivo enviado também exige senha e frase',rest(ana,OPEN,current='errada') is None and rest(ana,OPEN,phrase='x') is None and nws()==q0)
unlock(); ts=[]
for _ in range(9): ana.req('POST','index.php?r=backup.restaurar',{'e':'1','id':bid,'current':'errada','phrase':'restaurar backup','_csrf':ana.csrf(RP)}); ts.append(ana.st)
ok('muitas senhas erradas bloqueiam por um tempo',ts==[303]*8+[429] and nws()==q0,ts); unlock()
ana.post('idioma.salvar',{'idioma':'en'},'index.php?r=aparencia'); RS(ana); ok('a frase segue o idioma da tela','restore backup' in ana.t and nws()==q0); RS(ana,phrase=' Restore  BACKUP '); ok('restaura com a frase em inglês',nws()==q0+1 and 'restored and checked' in ana.t,c1(ana.t)[:300]); ana.post('idioma.salvar',{'idioma':'pt'},'index.php?r=aparencia')
unlock(); n0=int(sql('select max(id) from gf_workspaces')); RS(ana); nw=sql('select max(id) from gf_workspaces'); ok('restaura o automático em um espaço novo','restaurado e conferido' in ana.t and int(nw)==n0+1 and fig(ana,MES,1)==fig(ana,MES,nw))
marca=lambda w_:sql(f"select type,name,coalesce(std,'-') from gf_categories where workspace_id={w_} order by type,name"); ok('backup restaurado reconhece as categorias padrão',marca(nw)==marca(1)!='',marca(nw))
ana.post('administracao.backup-agora',{},AD); ok('fazer agora copia todos os espaços com lançamentos','Backups feitos: '+sql('select count(distinct workspace_id) from gf_entries')+'.' in ana.t,re.findall(r'role="(?:alert|status)">([^<]+)',ana.t))
sh(PHP,'sh','-c',f'mv {SB} {ROOT}app/storage/bk2; touch {ROOT}app/storage/backups; chown root {ROOT}app/storage/backups'); ana.post('administracao.backup-agora',{},AD); ok('falha de gravação aparece no painel','falharam' in ana.t and 'tentativa de backup falhou' in ana.t and sql('select min(backup_failed) from gf_workspaces where id=1')=='1'); ana.get(BK); ok('falha aparece no espaço','último backup automático falhou' in ana.t)
sh(PHP,'sh','-c',f'rm {ROOT}app/storage/backups; mv {ROOT}app/storage/bk2 {ROOT}app/storage/backups; rm -f {ROOT}app/storage/logs/erros-*.php'); ana.post('administracao.backup-agora',{},AD); ok('volta a funcionar e limpa o aviso','Backups feitos' in ana.t and 'tentativa de backup falhou' not in ana.t); unlock()
# ---------- nome do espaço restaurado
unlock(); nomes=lambda:sql('select name from gf_workspaces order by id desc limit 1'); orig=sql('select name from gf_workspaces where id=1'); usados=set(sql('select lower(name) from gf_workspaces where org_id=1').split('\n'))
novo=lambda suf:next(z for z in([orig+suf]+[f'{orig}{suf}_{i}' for i in range(2,99)]) if z.lower() not in usados)
q_=novo('_restaurado'); RS(ana); n1=nomes(); ok('espaço restaurado ganha o sufixo',n1==q_,(n1,q_)); usados.add(n1.lower()); q_=novo('_restaurado'); RS(ana); ok('restaurar de novo numera o nome',nomes()==q_!=n1 and re.search(r'_restaurado_\d+$',q_),(nomes(),q_)); usados.add(q_.lower()); unlock()
ana.post('idioma.salvar',{'idioma':'en'},'index.php?r=aparencia'); q_=novo('_restored'); RS(ana,phrase='restore backup'); ok('sufixo no idioma de quem restaura',nomes()==q_,(nomes(),q_)); ana.post('idioma.salvar',{'idioma':'pt'},'index.php?r=aparencia'); unlock()
for x_,y_ in(('Sítio_restaurado','Sítio_restaurado'),('Praia (restaurado)','Praia_restaurado'),('Lago_restored_3','Lago_restaurado'),('N'*80,'N'*69+'_restaurado')): rest(ana,forge(lambda d_:d_.update(name=x_))); ok('sufixo não se repete nem passa do limite: '+x_[:20],nomes()==y_,nomes()); unlock()
# ---------- apagar espaço
AD='index.php?r=administracao'; ws_=lambda i:sql(f'select count(*) from gf_workspaces where id={i}')=='1'
sql("update gf_workspaces set backup_every='nao'"); ana.get(BK); tr=sql(f"select max(id) from gf_workspaces"); RS(ana); alvo=sql('select max(id) from gf_workspaces'); unlock(); sql(f"insert into gf_members values ({alvo},{uid[E]},'admin',utc_timestamp())"); sql(f"update gf_workspaces set name='Sítio  <b>A&B</b>' where id={alvo}")
ana.post('administracao.backup-agora',{},AD); autos=sql(f'select file from gf_backups where workspace_id={alvo}').split(); FR='confirmo que quero apagar o espaço Sítio <b>A&B</b>'; EP=f'index.php?r=espaco.apagar&id={alvo}'
for who,cl in(('administrador só do espaço',edu),('leitor',lia),('estranho',xav)):
    cl.get('index.php?r=inicio'); tk_=cl.csrf(); ok(f'{who} não apaga espaço',(cl.req('GET',EP).st,cl.req('POST','index.php?r=espaco.apagar-enviar',{'id':alvo,'current':PW[E],'phrase':FR,'_csrf':tk_}).st)==((403,403) if cl is edu else (404,404)) and ws_(alvo))
ana.get(EP); ok('tela de apagar mostra a frase, o total e quem perde o acesso',all(z in ana.t for z in('confirmo que quero apagar o espaço Sítio','&lt;b&gt;A&amp;B','Edu Prado','name="current"')) and '<b>A&B' not in ana.t,c1(ana.t)[:900])
AP_=lambda **x:ana.post('espaco.apagar-enviar',{'id':alvo,'current':PW[A],'phrase':FR,**x},EP)
for nome,x in(('sem a frase',{'phrase':''}),('com o nome errado',{'phrase':'confirmo que quero apagar o espaço Outro'}),('sem o nome',{'phrase':'confirmo que quero apagar o espaço'}),('sem a senha',{'current':''}),('com a senha errada',{'current':'errada'})): AP_(**x); ok('não apaga '+nome,ws_(alvo) and 'role="alert"' in ana.t and 'name="phrase"' in ana.t,c1(ana.t)[:300])
unlock(); ts=[]
for _ in range(9): ana.req('POST','index.php?r=espaco.apagar-enviar',{'id':alvo,'current':'errada','phrase':FR,'_csrf':ana.csrf(EP)}); ts.append(ana.st)
ok('senhas erradas ao apagar bloqueiam por um tempo',ts==[303]*8+[429] and ws_(alvo),ts); unlock()
ana.csrf(EP); ana.req('POST','index.php?r=espaco.apagar-enviar',{'id':alvo,'current':PW[A],'phrase':FR,'_csrf':'x'}); ok('apagar exige o código do formulário',ana.st==403 and ws_(alvo)); ok('apagar não funciona por link',ana.req('GET','index.php?r=espaco.apagar-enviar&id='+alvo).st in(404,405) and ws_(alvo))
TB=[r_.split('\t')[0] for r_ in sql("select table_name from information_schema.columns where table_schema=database() and column_name='workspace_id'").split('\n')]; resto=lambda w_:{t_:sql(f'select count(*) from {t_} where workspace_id={w_}') for t_ in TB}
sh(PHP,'sh','-c',f'mv {SB} {ROOT}app/storage/bk2; touch {ROOT}app/storage/backups; chown root {ROOT}app/storage/backups'); r0=resto(alvo); AP_(); ok('se o último backup falha, nada é apagado',ws_(alvo) and resto(alvo)==r0 and 'nada foi apagado' in ana.t and sql('select count(*) from gf_deleted_workspaces')=='0',c1(ana.t)[:300])
sh(PHP,'sh','-c',f'rm {ROOT}app/storage/backups; mv {ROOT}app/storage/bk2 {ROOT}app/storage/backups; rm -f {ROOT}app/storage/logs/erros-*.php'); unlock()
figs=[fig(ana,m_,alvo) for m_ in('2025-03','2025-05',MES)]; outros=lambda:sql(f'select md5(group_concat(id,description,amount_cents,version order by id separator 0x7c)) from gf_entries where workspace_id<>{alvo}'); o0=outros(); lixo=resto(alvo)
AP_(); ok('apaga o espaço e tudo o que é dele','apagado' in ana.t and not ws_(alvo) and int(lixo['gf_entries'])>0 and int(lixo['gf_audit'])>0 and {v_ for k_,v_ in resto(alvo).items() if k_!='gf_audit'}=={'0'},(c1(ana.t)[:200],resto(alvo)))
ok('apagar não muda os outros espaços',outros()==o0); edu.req('GET',f'index.php?r=mes&e={alvo}'); ok('quem participava perde o acesso na hora',edu.st==404); ok('exclusão fica no registro',sql("select details from gf_audit where action='espaco.apagado' and workspace_id="+alvo+" and org_id=1 and user_id="+uid[A])=='Sítio  <b>A&B</b>')
did,df=sql('select id,file from gf_deleted_workspaces').split('\t'); ok('backups automáticos do espaço somem e o último fica',autos and all(sh(PHP,'ls',SB+f).returncode for f in autos) and sh(PHP,'stat','-c','%a',SB+df).stdout.strip()=='600')
ana.post('administracao.backups',{'guardar':'1','current':PW[A]},AD); ok('o limite de quantidade não remove o último backup',sh(PHP,'ls',SB+df).returncode==0); ana.post('administracao.backups',{'guardar':'3'},AD)
DP=f'index.php?r=restaurar&e=0&id={did}'; ana.get('index.php?r=restaurar'); ok('último backup aparece para o administrador do sistema','espaço apagado' in ana.t and 'e=0&' in ana.t)
for who,cl in(('administrador só do espaço',edu),('estranho',xav)): cl.get('index.php?r=restaurar'); a_='espaço apagado' in cl.t; tk_=cl.csrf('index.php?r=inicio'); ok(f'{who} não alcança o backup do espaço apagado',not a_ and cl.req('GET',DP).st==404 and cl.req('POST','index.php?r=backup.restaurar',{'e':0,'id':did,'current':'x','phrase':'restaurar backup','_csrf':tk_}).st==404)
unlock(); ana.post('backup.restaurar',{'e':0,'id':did,'current':PW[A],'phrase':'restaurar backup'},DP); vv=sql('select max(id) from gf_workspaces'); ok('espaço apagado volta igual','restaurado e conferido' in ana.t and nomes()=='Sítio  <b>A&B</b>_restaurado' and [fig(ana,m_,vv) for m_ in('2025-03','2025-05',MES)]==figs,(nomes(),c1(ana.t)[:200])); unlock()
XP=f'index.php?r=administracao.backup&id={did}'; XF='confirmo que quero excluir o backup do espaço Sítio <b>A&B</b>'; tem=lambda:(sql(f'select count(*) from gf_deleted_workspaces where id={did}'),sh(PHP,'ls',SB+df).returncode)==('1',0); XX=lambda **x:ana.post('administracao.backup-excluir',{'id':did,'current':PW[A],'phrase':XF,**x},XP)
for who,cl in(('administrador só do espaço',edu),('estranho',xav)): cl.get('index.php?r=inicio'); tk_=cl.csrf(); ok(f'{who} não exclui backup de espaço apagado',(cl.req('GET',XP).st,cl.req('POST','index.php?r=administracao.backup-excluir',{'id':did,'current':'x','phrase':XF,'_csrf':tk_}).st)==(404,404) and tem())
ana.get('index.php?r=restaurar'); ok('só backup de espaço apagado tem Excluir',len(re.findall('r=administracao.backup&',ana.t))==int(sql('select count(*) from gf_deleted_workspaces'))>0)
ana.get(XP); ok('tela de excluir backup mostra a frase','confirmo que quero excluir o backup do espaço Sítio' in ana.t and '<b>A&B' not in ana.t)
for nome,x in(('sem a frase',{'phrase':''}),('com a frase de apagar espaço',{'phrase':FR}),('com a senha errada',{'current':'errada'})): XX(**x); ok('não exclui o backup '+nome,tem() and 'role="alert"' in ana.t and 'name="phrase"' in ana.t)
unlock(); ana.csrf(XP); ana.req('POST','index.php?r=administracao.backup-excluir',{'id':did,'current':PW[A],'phrase':XF,'_csrf':'x'}); ok('excluir backup exige o código do formulário',ana.st==403 and tem())
if KIND=='apache':  # o outro ambiente roda como root, que remove qualquer arquivo
    sh(PHP,'sh','-c',f'chown root {SB}; chmod 755 {SB}'); XX(); ok('se o arquivo não sai do disco, continua na lista',tem() and 'nada foi excluído' in ana.t,c1(ana.t)[:300]); sh(PHP,'sh','-c',f'chown www-data {SB}; chmod 700 {SB}'); unlock()
XX(); ok('exclui o backup do servidor',not tem() and sh(PHP,'ls',SB+df).returncode!=0 and sql(f'select count(*) from gf_deleted_workspaces where id={did}')=='0' and 'excluído do servidor' in ana.t,c1(ana.t)[:300]); ok('excluir não mexe no espaço restaurado',ws_(vv) and ana.req('GET',DP).st==404 and sql("select count(*) from gf_audit where action='backup.excluido'")=='1'); unlock()
vz=ana.post('espaco.criar',{'name':'Vazio','kind':'casa'},'index.php'); vi=sql("select id from gf_workspaces where name='Vazio'"); ana.post('espaco.apagar-enviar',{'id':vi,'current':PW[A],'phrase':'Confirmo que quero apagar o  espaço VAZIO'},f'index.php?r=espaco.apagar&id={vi}'); ok('apaga espaço sem lançamentos',not ws_(vi)); unlock()
ok('administrador do sistema não apaga espaço de outra organização',ana.req('GET',f'index.php?r=espaco.apagar&id={xw}').st==404); ok('painel lista as organizações, sem os espaços','r=organizacao&amp;o=2' in ana.get(AD).t and 'Loja do Xavier' not in ana.t,c1(ana.t)[:600])
# ---------- senha em ações sensíveis, convites, senha dos backups, bloqueio de login e memória
E1='index.php?r=espaco&id=1'; unlock()
ok('baixar backup exige a senha de acesso',mk(current='')[0]==303 and mk(current='errada')[0]==303); unlock()
sql(f"update gf_members set role='editor' where workspace_id=1 and user_id={uid[E]}"); papel=lambda:sql(f'select role from gf_members where workspace_id=1 and user_id={uid[E]}')
ana.post('espaco.papel',{'id':1,'user':uid[E],'role':'admin'},E1); ok('promover a administrador pede a senha',papel()=='editor' and 'name="current"' in ana.t and 'Edu Prado' in ana.t); ana.post('espaco.papel',{'id':1,'user':uid[E],'role':'admin','current':'errada'},E1); ok('senha errada não promove',papel()=='editor' and 'role="alert"' in ana.t)
ana.post('espaco.papel',{'id':1,'user':uid[E],'role':'admin','current':PW[A]},E1); ok('promove com a senha',papel()=='admin')
ana.post('espaco.convidar',{'id':1,'email':'adm@exemplo.test','role':'admin'},E1); ok('convidar administrador pede a senha','name="current"' in ana.t and sql("select count(*) from gf_invites where email='adm@exemplo.test'")=='0')
unlock(); tz=invite(edu,1,'alt@exemplo.test','admin'); ok('convite de administrador vale',C().req('GET','index.php?r=convite&t='+tz).st==200)
ana.post('espaco.papel',{'id':1,'user':uid[E],'role':'editor'},E1); ok('rebaixar cancela os convites de quem os fez',C().req('GET','index.php?r=convite&t='+tz).st==404 and sql("select count(*) from gf_invites where email='alt@exemplo.test'")=='0')
sql(f"update gf_members set role='admin' where workspace_id=1 and user_id={uid[E]}"); tz=invite(edu,1,'alt@exemplo.test','admin'); sql(f"update gf_members set role='leitor' where workspace_id=1 and user_id={uid[E]}"); ok('convite só vale enquanto quem convidou administra',C().req('GET','index.php?r=convite&t='+tz).st==404)
sql(f"update gf_members set role='admin' where workspace_id=1 and user_id={uid[E]}"); ana.post('espaco.remover',{'id':1,'user':uid[E]},E1); ok('remover cancela os convites da pessoa',sql("select count(*) from gf_invites where email='alt@exemplo.test'")=='0'); sql(f"insert into gf_members values (1,{uid[E]},'admin',utc_timestamp())")
# sem envio de e-mail
cfg=lambda h_:(sh(PHP,'php','-r',"$f='%sapp/config/config.php';$c=require $f;$c['smtp']['host']='%s';file_put_contents($f,'<?php return '.var_export($c,true).';');"%(ROOT,h_)),time.sleep(5)); cfg('')
unlock(); edu.post('espaco.convidar',{'id':1,'email':'semlink@exemplo.test','role':'leitor'},E1); ok('sem e-mail, quem convida não vê o link','id="link"' not in edu.t and 'peça o link a quem administra o sistema' in edu.t,c1(edu.t)[:400])
edu.post('espaco.convidar',{'id':1,'email':X,'role':'leitor'},E1); r1=re.search(r'role="status">([^<]+)',edu.t).group(1); edu.post('espaco.convidar',{'id':1,'email':'outro9@exemplo.test','role':'leitor'},E1); ok('a mensagem não revela se o e-mail já tem conta',r1==re.search(r'role="status">([^<]+)',edu.t).group(1))
xav.get('index.php?r=inicio'); vid=sql(f"select id from gf_invites where email='{X}' and workspace_id=1"); ok('quem já tem conta vê o convite nos seus espaços','Edu Prado convidou você' in xav.t and 'Aceitar convite' in xav.t)
lia.csrf('index.php?r=seguranca'); lia.post('convite.aceitar',{'id':vid},follow=False); ok('ninguém aceita convite de outra pessoa pelo número',lia.st==403); xav.post('convite.aceitar',{'id':vid},'index.php?r=inicio'); ok('aceita sem link',sql(f'select role from gf_members where workspace_id=1 and user_id={uid[X]}')=='leitor'); sql(f'delete from gf_members where workspace_id=1 and user_id={uid[X]}; delete from gf_org_members where org_id=1 and user_id={uid[X]}')
pid=sql("select id from gf_invites where email='semlink@exemplo.test'"); edu.csrf('index.php?r=seguranca'); edu.post('administracao.convite',{'id':pid},follow=False); ok('só o administrador do sistema gera o link',edu.st==404)
ana.post('administracao.convite',{'id':pid},AD); lk=re.search(r'id="link" class="break">([^<]+)',ana.t); tz=U.parse_qs(U.urlparse(html.unescape(lk.group(1))).query)['t'][0]; ok('link gerado abre o cadastro, e o espaço registra',C().req('GET','index.php?r=convite&t='+tz).st==200 and sql("select count(*) from gf_audit where action='convite.link' and workspace_id=1")=='1'); ok('link aparece uma vez só','id="link"' not in ana.get(AD).t)
cfg(gw); sql('delete from gf_invites')
# senha dos backups automáticos
unlock(); SA='mesa torta canta alto'; ana.get(BK); ab=int(sql('select count(*) from gf_backups where workspace_id=1 and locked=0')); SS=lambda **x:ana.post('backup.senha',{'e':1,'secret':SA,'secret2':SA,'current':PW[A],'antigos':'1',**x},BK); tem=lambda:sql('select backup_public is not null from gf_workspaces where id=1')=='1'
for nome,x in(('curta',dict(secret='curta',secret2='curta')),('diferente na repetição',dict(secret2='outra coisa aqui')),('vazia',dict(secret='',secret2='')),('sem a senha de acesso',dict(current='')),('com a senha de acesso errada',dict(current='x'))): SS(**x); ok('recusa senha de backup '+nome,not tem() and 'role="alert"' in ana.t)
for who,cl,cd in(('leitor',lia,403),('estranho',xav,404)): cl.csrf('index.php?r=seguranca'); cl.post('backup.senha',{'e':1,'secret':SA,'secret2':SA,'current':PW[L]},follow=False); ok(f'{who} não define a senha dos backups',cl.st==cd and not tem())
unlock(); vb=sql('select max(id) from gf_backups where workspace_id=1'); va=sql(f'select file from gf_backups where id={vb}'); SS(); ok('define a senha e fecha os já guardados',ab>0 and tem() and 'Senha dos backups automáticos salva' in ana.t and sql('select min(locked) from gf_backups where workspace_id=1')=='1' and va not in files(1) and set(sql('select file from gf_backups where workspace_id=1').split())<=set(files(1)),(c1(ana.t)[:300],files(1)))
dump=sql('select backup_public,backup_private from gf_workspaces where id=1'); ok('a senha não fica no servidor',SA not in dump and 'PRIVATE KEY' not in dump and sh(PHP,'grep','-rl',SA,ROOT+'app').stdout=='')
ana.post('administracao.backup-agora',{},AD); nb_=sql('select max(id) from gf_backups where workspace_id=1'); ff_=sql(f'select file from gf_backups where id={nb_}'); hd=subprocess.run(['docker','exec',PHP,'head','-c','46',SB+ff_],capture_output=True).stdout; ok('o backup automático novo sai fechado',b'BACKUP 1 chave' in hd and b'aberto' not in hd,hd)
for i_,qual in((vb,'antigo'),(nb_,'novo')):
    unlock(); n0=nws(); R_=lambda **x:ana.post('backup.restaurar',{'e':1,'id':i_,'current':PW[A],'phrase':'restaurar backup',**x},f'index.php?r=restaurar&e=1&id={i_}'); R_(); s0=nws()==n0 and 'Este backup tem senha' in ana.t; R_(secret='errada errada'); s1=nws()==n0 and 'incorreta' in ana.t; R_(secret=SA); ok(f'backup {qual} com senha só abre com ela',s0 and s1 and nws()==n0+1 and fig(ana,MES,1)==fig(ana,MES,sql('select max(id) from gf_workspaces')),(s0,s1,c1(ana.t)[:300]))
unlock(); cf=raw(ana,'backup.guardado',{'e':1,'id':nb_,'current':PW[A],'_csrf':ana.csrf(BK)})[2]; ok('arquivo baixado com senha restaura',rest(ana,cf,SA)); ok('arquivo com senha alterado é recusado',rest(ana,cf[:-1]+bytes([cf[-1]^1]),SA) is None)
unlock(); SS(secret='outra senha bem longa',secret2='outra senha bem longa'); n0=nws(); unlock(); i_=nb_; R_(secret=SA); ok('trocar a senha não invalida os backups antigos',nws()==n0+1)
unlock(); SS(tirar='1'); ok('tira a senha dos próximos',not tem() and sql(f'select locked from gf_backups where id={nb_}')=='1')
# espaço alheio apagado e restaurado volta para os donos
unlock(); xav.post('espaco.criar',{'name':'Quitanda','kind':'negocio'},'index.php'); qi=sql("select id from gf_workspaces where name='Quitanda'"); sql(f"insert into gf_org_members values({ox},{uid[L]},0,utc_timestamp()); insert into gf_members values({qi},{uid[L]},'leitor',utc_timestamp())"); xav.post('backup.senha',{'e':qi,'secret':SA,'secret2':SA,'current':PW[X]},f'index.php?r=backup&e={qi}')
xav.post('espaco.apagar-enviar',{'id':qi,'current':PW[X],'phrase':'confirmo que quero apagar o espaço Quitanda'},f'index.php?r=espaco.apagar&id={qi}'); di=sql('select max(id) from gf_deleted_workspaces'); RD=lambda **x:ana.post('backup.restaurar',{'e':0,'id':di,'current':PW[A],'phrase':'restaurar backup',**x},f'index.php?r=restaurar&e=0&id={di}')
n0=nws(); RD(); ok('o último backup usa a senha do espaço',nws()==n0 and 'Este backup tem senha' in ana.t); RD(secret=SA); nq=sql('select max(id) from gf_workspaces'); ok('espaço alheio restaurado volta para os donos, não para o administrador',nws()==n0+1 and sql(f'select group_concat(user_id,role order by user_id) from gf_members where workspace_id={nq}')==f'{uid[L]}leitor' and xav.req('GET',f'index.php?r=mes&e={nq}').st==200 and ana.req('GET',f'index.php?r=mes&e={nq}').st==404,sql(f'select * from gf_members where workspace_id={nq}')); sql(f'delete from gf_members where workspace_id={nq}; delete from gf_org_members where org_id={ox} and user_id={uid[L]}')
# bloqueio de login: o aparelho conhecido tem limite próprio
unlock(); fora=lambda n_:sh(PHP,'php','-r',"require '%sapp/vendor/autoload.php';foreach(['login-conta:%s'=>200,'login-ip:%s'=>200] as $k=>$v)Gf\\Db::run('REPLACE INTO gf_rate_limits VALUES(?,?,UTC_TIMESTAMP()+INTERVAL 1 HOUR)',[Gf\\Crypto::mac($k,'rate'),$v]);"%(ROOT,n_,gw)); fora(X)
novo_=login1(X); ok('aparelho desconhecido respeita o limite geral',novo_.first==429); dv=C(); dv.ck={'gf_aparelho':xav.ck['gf_aparelho']}; login1(X,cl=dv); ok('aparelho conhecido entra mesmo com a conta sob ataque',dv.first==303 and 'r=codigo.enviar' in dv.t,(dv.first,c1(dv.t)[:200]))
dv=C(); dv.ck={'gf_aparelho':xav.ck['gf_aparelho']}; st=[login1(X,'errada errada',cl=dv).first for _ in range(11)]; ok('aparelho conhecido também tem limite',st==[303]*10+[429],st)
fora(E); dv=C(); dv.ck={'gf_aparelho':xav.ck['gf_aparelho']}; login1(E,cl=dv); ok('aparelho de uma pessoa não serve para outra',dv.first==429); dv=C(); dv.ck={'gf_aparelho':xav.ck['gf_aparelho'][:-1]+'g'}; fora(X); login1(X,cl=dv); ok('marca de aparelho alterada não vale',dv.first==429); unlock()
# arquivos que estouram a memória são recusados com aviso
bomba=lambda t_:OPEN.split(b'\n',1)[0]+b'\n'+gzip.compress(t_)
for nome,t_ in(('muitas listas vazias',b'{"a":['+b'[],'*18_000_000+b'[]]}'),('listas pequenas',b'{"a":['+b'[1],'*12_000_000+b'[1]]}'),('objetos',b'{"a":['+b'{"b":1},'*6_000_000+b'{}]}')): unlock(); ok('backup com '+nome+' é recusado com aviso',rest(ana,bomba(t_)) is None and ana.first==303 and 'grande demais' in ana.t,(ana.first,c1(ana.t)[:200]))
def bz(**p_):
    b_=io.BytesIO(); z_=zipfile.ZipFile(b_,'w',zipfile.ZIP_DEFLATED); [z_.writestr(k.replace('__','/')+'.xml',v) for k,v in p_.items()]; z_.close(); return b_.getvalue()
def manda(dt_):
    unlock(); tk_=ana.csrf('index.php?r=importar&e=1'); bd='xxFRxx'; z_=f'--{bd}\r\nContent-Disposition: form-data; name="_csrf"\r\n\r\n{tk_}\r\n--{bd}\r\nContent-Disposition: form-data; name="e"\r\n\r\n1\r\n--{bd}\r\nContent-Disposition: form-data; name="file"; filename="a.xlsx"\r\n\r\n'.encode()+dt_+f'\r\n--{bd}--\r\n'.encode()
    q=http.client.HTTPConnection('127.0.0.1',PORT,timeout=60);q.request('POST',B+'index.php?r=importar.enviar',z_,{'Host':'exemplo.test','X-Forwarded-Proto':'https','Cookie':'; '.join(f'{k}={v}' for k,v in ana.ck.items()),'Content-Type':'multipart/form-data; boundary='+bd}); s_=q.getresponse().status; ana.get('index.php?r=importar&e=1'); return s_,'grande demais' in ana.t
ok('planilha com milhões de textos é recusada com aviso',manda(bz(xl__workbook='<workbook/>',xl__sharedStrings='<sst>'+'<si/>'*5_800_000+'</sst>'))==(303,True),c1(ana.t)[:300])
lg=[l_ for l_ in subprocess.run(['docker','logs',PHP],capture_output=True,text=True).stderr.split('\n') if 'Allowed memory' in l_]; ok('nenhum pedido caiu por falta de memória',not lg,lg[:2]); unlock()
# ---------- aparência
unlock(); look=lambda t:(re.search(r'<html[^>]*data-tema="(\w+)"',t).group(1),re.search(r'id="escuro" media="([^"]+)"',t).group(1)); AP='index.php?r=aparencia'
ok('tema inicial segue o aparelho',look(ana.get(AP).t)==('tinta','(prefers-color-scheme: dark)'),ana.t[:900])
ana.post('aparencia.salvar',{'tema':'vinho','modo':'escuro'},AP); ok('escolhe tema e modo','Aparência salva' in ana.t and look(ana.t)==('vinho','all') and look(ana.get('index.php?r=mes&e=1').t)==('vinho','all'))
ok('tema é de cada pessoa',look(edu.get('index.php?r=mes&e=1').t)==('tinta','(prefers-color-scheme: dark)'))
z=C(); z.ck={'gf_tema':ana.ck.get('gf_tema','')}; ok('tela de entrada lembra o tema do navegador',look(z.get().t)==('vinho','all')); ok('página de erro mantém o tema',look(ana.get('index.php?r=naoexiste').t)==('vinho','all'))
z.ck={'gf_tema':'"><script>x</script>.escuro'}; ok('tema forjado no cookie é ignorado',look(z.get().t)==('tinta','all') and '<script>x' not in z.t)
for x in({'tema':'../x','modo':'claro'},{'tema':'mata','modo':'x'},{}): ana.post('aparencia.salvar',x,AP); ok(f'recusa aparência inválida {x}','Escolha um dos temas' in ana.t and look(ana.t)==('vinho','all'))
ana.csrf(AP); ana.req('POST','index.php?r=aparencia.salvar',{'tema':'mata','modo':'claro','_csrf':'x'}); ok('trocar tema exige o código do formulário',ana.st==403 and sql(f"select theme from gf_users where id={uid[A]}")=='vinho'); ok('trocar tema exige login',C().req('GET',AP).st==303)
ana.get('index.php?r=mes&e=1&mes=2025-03'); ok('receita e despesa têm classes de cor diferentes','class="in">+ R$' in ana.t and 'class="out">− R$' in ana.t); ana.get('index.php?r=mes&e=1&mes=2025-04'); ok('aplicação em investimento não usa a cor de despesa','class="inv">− R$' in ana.t)
ok('fonte carrega do próprio site',"font-src 'self'" in ana.h['Content-Security-Policy'] and C().req('GET','assets/archivo.woff2').st==200)
# ---------- idiomas, celular e rodapé
LG='index.php?r=aparencia'; tag=lambda c:re.search(r'<html lang="([^"]+)"',c.t).group(1); foot=lambda c:re.search(r'<footer.*?</footer>',c.t,re.S).group(0)
c=C().get(); ok('sem escolha, a entrada abre em português',tag(c)=='pt-BR' and 'hreflang' not in c.t and all(x in foot(c) for x in('idioma=en','idioma=es','https://carreira.bernardi.inf.br/','Lucas José Bernardi','webfinance/blob/main/LICENSE')))
ok('quem não entrou não vê a versão','0.' not in re.sub(r'<[^>]+>','',foot(c)),foot(c)); ana.get('index.php?r=inicio'); ok('quem entrou vê versão e autoria','Versão ' in foot(ana) and 'Lucas José Bernardi' in foot(ana) and 'Licença <a ' in foot(ana),foot(ana))
ana.get('index.php?r=sobre'); so=ana.t.split('<main')[1].split('</main>')[0]; libs=re.findall(r'https://github\.com/\S+',open('LICENCAS.txt',encoding='utf8').read())
ok('Sobre mostra versão, autoria e licença',ana.st==200 and 'Versão ' in so and 'https://carreira.bernardi.inf.br/' in so and 'webfinance/blob/main/LICENSE' in so and 'aria-current="page">Sobre' in ana.t,so[:500]); ok('Sobre lista as bibliotecas de LICENCAS.txt',len(libs)==7 and so.count('<tr><td>')==7 and all(f'"{x}"' in so for x in libs),so); ok('Sobre exige login',C().req('GET','index.php?r=sobre').st==303)
def manual(cl):
    cl.get('index.php?r=manual'); b=cl.t.split('<main')[1].split('</main>')[0]; nav,txt=b.split('</nav>',1); ids=re.findall(r'<h[23] id="([^"]+)"',txt); return b,nav,txt,ids,re.findall(r'href="#([^"]+)"',nav)
b_,nav_,txt_,ids_,hr_=manual(ana); ok('manual abre com sumário de todas as seções e tópicos',ana.st==200 and 'Sumário' in nav_ and len(ids_)>40 and hr_==ids_ and txt_.count('<section')==7 and txt_.count('href="#sumario"')==7,(ana.st,len(ids_),len(hr_)))
ok('manual está no menu e marca a página atual','aria-current="page">Manual<' in ana.t and '>Manual</a>' in edu.get('index.php?r=inicio').t); ok('manual não cria script nem recurso externo',not re.search(r'<(script|img|iframe|style)|style=|https?://[^<]*"',b_)); ok('ids da página do manual não se repetem',(lambda i:len(i)==len(set(i)))(re.findall(r'\bid="([^"]+)"',ana.t)))
AJ=('inicio','mes','lancamento.novo','cartoes','fixas','relatorios','irpf','contas','carteiras','investimentos','emprestimos','categorias','importar','backup','restaurar','aparencia','seguranca','administracao','sobre')
for r in AJ:
    ana.get(f'index.php?r={r}&e=1'); m_=re.search(r'<p class="help"><a href="([^"]+)" target="_blank" rel="noopener"',ana.t); l_=ana.req('GET',html.unescape(m_.group(1))).loc if m_ else ''; ok('ajuda da tela abre o assunto: '+r,l_.startswith('index.php?r=manual#') and U.unquote(l_.split('#')[1]) in ids_,(m_,l_))
ok('manual não mostra o link de ajuda','class="help"' not in ana.get('index.php?r=manual').t); lo=lambda q:ana.req('GET','index.php?r=ajuda&de='+q); ok('ajuda ignora endereço desconhecido',all((lo(q).st,ana.loc)==(303,'index.php?r=manual') for q in('','xx','https://exemplo.test','%0d%0aX-Y:%20z'))); ok('ajuda exige login',C().req('GET','index.php?r=ajuda&de=mes').loc=='index.php?r=entrar')
lia.get('index.php?r=manual'); ok('leitor abre o manual',lia.st==200 and 'Sumário' in lia.t); ok('manual exige login',C().req('GET','index.php?r=manual').st==303)
c.get('index.php?r=entrar&idioma=en'); ok('endereço escolhe o idioma da entrada',tag(c)=='en' and 'Password' in c.t and c.ck.get('gf_idioma')=='en',c.set); c.get('index.php?r=esqueci'); ok('o navegador lembra o idioma',tag(c)=='en')
c.get('index.php?r=entrar&idioma=<script>'); ok('idioma inválido é ignorado',tag(c)=='en' and '<script>' not in c.t)
ana.post('idioma.salvar',{'idioma':'xx'},LG); ok('recusa idioma fora da lista','Escolha um dos idiomas' in ana.t and sql(f"select lang from gf_users where id={uid[A]}")=='pt')
ana.csrf(LG); ana.req('POST','index.php?r=idioma.salvar',{'idioma':'en','_csrf':'x'}); ok('trocar idioma exige o código do formulário',ana.st==403 and sql(f"select lang from gf_users where id={uid[A]}")=='pt')
def csv(cl): return cl.req('GET','index.php?r=relatorios.csv&e=1&periodo=mes&mes=2025-03').t
ana.get('index.php?r=relatorios&e=1&periodo=mes&mes=2025-03'); vals=lambda t:re.findall(r'R\$(?:&nbsp;|\s|\xa0)(-?[\d.,]+)',t); vpt=vals(ana.t); cpt=csv(ana)
ana.post('idioma.salvar',{'idioma':'en'},LG); ok('troca para inglês',tag(ana)=='en' and 'Language and currency saved.' in ana.t); edu.get('index.php?r=aparencia'); ok('o idioma é de cada pessoa',tag(edu)=='pt-BR')
ana.get('index.php?r=relatorios&e=1&periodo=mes&mes=2025-03'); sw=lambda v:v.translate(str.maketrans('.,',',.')); ok('mesmos valores no formato inglês',vpt and [sw(v) for v in vpt]==vals(ana.t),(vpt[:5],vals(ana.t)[:5])); ok('mês em inglês','March 2025' in ana.t)
cen=csv(ana); rows=lambda t:len(t.strip().splitlines()); ok('CSV em inglês usa vírgula e ponto decimal',rows(cpt)==rows(cen)>1 and cen.lstrip('\ufeff').splitlines()[0].count(',')>=5 and re.search(r'2025-03-\d\d',cen),cen[:300])
for r in('mes','lancamento.novo','contas','cartoes','emprestimos','investimentos','fixas','categorias','relatorios','irpf','backup','restaurar','administracao','manual','sobre'):
    ana.get(f'index.php?r={r}&e=1'); body=re.sub(r'<option.*?</option>|<td.*?</td>|<li>.*?</li>|<[^>]+>',' ',ana.t.split('<main')[1].split('</main>')[0],flags=re.S); ok('tela em inglês sem sobra: '+r,ana.st==200 and not re.search(r'\b(Salvar|Editar|Valor|Conta|Cartão|Nenhum\w*|Lançamento\w*|Despesas?|Receitas?|Data|Nome|Tipo)\b',body),body[:500])
CT='index.php?r=categorias&e=1'; tela=lambda cl,q:cl.get('index.php?e=1&'+q).t.split('<main')[1]
for nome,q in(('mês','r=mes&mes=2025-03'),('relatório','r=relatorios&periodo=mes&mes=2025-03'),('formulário','r=lancamento.novo'),('contas fixas','r=fixas'),('categorias','r=categorias')):
    x,y=tela(ana,q),tela(edu,q); ok('categoria padrão no idioma de cada pessoa: '+nome,all(w in x for w in(['Food'] if nome not in('contas fixas',) else ['Housing'])) and 'Alimentação' not in x and 'Habitação' not in x and 'Food' not in y and ('Alimentação' in y or 'Habitação' in y),x[:300])
ok('categoria padrão traduzida no CSV','Food' in cen and 'Alimentação' not in cen and 'Alimentação' in cpt)
nomes=re.findall(r'<tr><td>([^<]+)',tela(ana,'r=categorias').split('</table>')[0]); ok('categorias em ordem alfabética no idioma',len(nomes)>8 and nomes==sorted(nomes,key=str.lower),nomes)
CS=lambda f:ana.post('categoria.salvar',{'e':1,**f},CT); CS({'name':'Viagens','type':'despesa'}); ok('categoria personalizada não é traduzida','Viagens' in tela(ana,'r=categorias') and 'Viagens' in tela(edu,'r=categorias') and sql("select std is null from gf_categories where workspace_id=1 and name='Viagens'")=='1')
qc=lambda:sql('select count(*) from gf_categories where workspace_id=1'); q0=qc(); [CS({'name':v,'type':'despesa'}) for v in('Food','Alimentación','alimentacao')]; ok('não repete categoria padrão em outro idioma',qc()==q0 and 'already exists' in ana.t.lower() or qc()==q0 and 'already' in ana.t,ana.t[:300])
ci=cat('Crianças'); std=lambda:sql(f"select concat(name,'|',coalesce(std,'-')) from gf_categories where id={ci}"); ren=lambda v:CS({'id':ci,'version':sql(f'select version from gf_categories where id={ci}'),'name':v})
ren('Children'); ok('salvar sem mudar o nome mantém a categoria padrão',std()=='Crianças|Crianças',std()); ren('Kids'); ok('renomear torna personalizada',std()=='Kids|-' and 'Kids' in tela(edu,'r=categorias'),std()); ren('Children'); ok('voltar ao nome padrão desfaz',std()=='Crianças|Crianças',std())
ana.post('idioma.salvar',{'idioma':'es'},LG); ok('troca para espanhol',tag(ana)=='es' and 'Idioma guardado.' in ana.t and 'elige tu moneda' in ana.t); ana.get('index.php?r=mes&e=1&mes=2025-03'); ok('ajuda leva ao assunto no idioma da pessoa',U.unquote(ana.req('GET','index.php?r=ajuda&de=mes').loc).endswith('#m-mes')); ok('manual em espanhol','Contenido' in manual(ana)[1] and 'Uso diario' in ana.t); ana.get('index.php?r=mes&e=1&mes=2025-03'); ok('mês em espanhol','arzo de 2025' in ana.t and 'Movimientos' in ana.t)
MAIL.clear(); d=C(); d.get('index.php?r=esqueci&idioma=es'); d.post('esqueci.enviar',{'email':'nada@exemplo.test'}); ok('mensagem da recuperação no idioma','Si existe una cuenta' in d.t,d.t)
ana.post('idioma.salvar',{'idioma':'pt'},LG); ok('volta ao português',tag(ana)=='pt-BR'); unlock()
r=sh(PHP,'php','-r',"require '%sapp/vendor/autoload.php';foreach(['pt','es','en'] as $l){Gf\\Lang::use($l);foreach(['1.234,56','1,234.56','12,5','12.50','1.234','1,234','70+138,50'] as $v){try{echo Gf\\Money::parse($v,'BRL'),' ';}catch(Gf\\UserError){echo '- ';}}}"%ROOT).stdout.split(); BR=['123456','-','1250','1250','123400','-','20850']
ok('valores digitados em cada idioma',r==BR+BR+['-','123456','1250','1250','-','123400','20850'],r)
c=C().req('GET','index.php?r=manifesto&idioma=en'); mf=json.loads(c.t); ok('manifesto para instalar no celular','manifest+json' in c.h['Content-Type'] and mf['display']=='standalone' and mf['scope']==B and mf['short_name']=='Finance' and all(C().req('GET',i['src'][len(B):]).st==200 for i in mf['icons']),mf)
c=C().req('GET','sw.js'); ok('service worker só guarda a página sem internet',c.st==200 and 'javascript' in c.h['Content-Type'] and c.t.count('.add(')==1 and '.put(' not in c.t and C().req('GET','assets/offline.html').st==200)
# ---------- moedas e carteiras
def envia(cl,r_,f,ws,page=None): return cl.post(r_,{'e':ws,**f},page or f'index.php?r=contas&e={ws}')
def anota(cl,tipo,desc,val,data,onde,ct,ws,**x): return envia(cl,'lancamento.criar',{'type':tipo,'description':desc,'amount':val,'date':data,'where':onde,'category':ct,'paid':'1',**x},ws)
unlock(); eu=lambda em:sql(f"select concat(lang,':',currency) from gf_users where id={uid[em]}"); LI=lambda cl,**f:cl.post('idioma.salvar',f,LG)
ok('voltar ao português volta ao real',eu(A)=='pt:BRL',eu(A))
LI(ana,idioma='en',moeda='BRL'); ok('sem o app.js, inglês troca para dólar',eu(A)=='en:USD',eu(A)); LI(ana,idioma='pt',moeda='EUR',visto='1'); ok('quem viu a troca pode escolher outra moeda',eu(A)=='pt:EUR',eu(A))
LI(ana,idioma='pt',moeda='JPY'); ok('trocar só a moeda não mexe no idioma',eu(A)=='pt:JPY',eu(A)); LI(ana,idioma='es',moeda='JPY'); ok('espanhol pede a moeda na lista',eu(A)=='es:' and re.search(r'<option value="" selected>Selecciona en la lista',ana.t),(eu(A)))
LI(ana,idioma='es',moeda=''); ok('não salva sem moeda',eu(A)=='es:' and 'Elige una de las monedas' in ana.t)
for x_ in('BTC','XYZ','brl','BGN',"' or 1=1"): LI(ana,idioma='es',moeda=x_); ok('recusa moeda fora da lista: '+x_,eu(A)=='es:' and 'Elige una de las monedas' in ana.t,eu(A))
ana.get(LG); lista_=re.findall(r'<option value="([A-Z]{3})"',ana.t); ok('lista tem as moedas oficiais, sem criptomoedas nem fundos',len(lista_)==155 and {'BRL','USD','EUR','ARS','XCG','ZWG','VED'}<=set(lista_) and not {'BTC','XAU','CLF','BGN','ANG'}&set(lista_),len(lista_))
ana.post('espaco.criar',{'name':'Moedas','kind':'casa'},'index.php'); mw=sql("select max(id) from gf_workspaces"); CW=f'index.php?r=carteiras&e={mw}'
W=lambda cl,nome_,ws=None,**f:envia(cl,'carteira.salvar',{'name':nome_,'opening':'0','opening_date':'2025-01-01',**f},ws or mw,CW); ct_=lambda n_,c_='concat(kind,char(58),currency,char(58),opening_cents)':sql(f"select {c_} from gf_accounts where workspace_id={mw} and name='{n_}'")
W(ana,'Sem moeda'); ok('sem moeda escolhida não cria carteira física',ct_('Sem moeda')=='' and 'Elige antes tu moneda' in ana.t and 'Todavía no elegiste tu moneda' in ana.t)
W(ana,'Cofre BTC',cripto='1',moeda='BTC',opening='0,00000001'); ok('cripto não depende da moeda da pessoa',ct_('Cofre BTC')=='cripto:BTC:1',ct_('Cofre BTC'))
LI(ana,idioma='pt'); W(ana,'Bolso',opening='1.000,50',moeda='BTC'); ok('desmarcada usa a moeda do menu, mesmo se vier uma cripto',ct_('Bolso')=='carteira:BRL:100050',ct_('Bolso'))
for x_ in('','USD','DOGE','btc'): W(ana,'Ruim',cripto='1',moeda=x_); ok(f'recusa cripto fora da lista: "{x_}"',ct_('Ruim')=='' and 'criptomoedas da lista' in ana.t)
ana.get(CW); ok('lista tem 10 criptomoedas',re.findall(r'<option value="([A-Z]+)"',ana.t)==['BTC','ETH','USDT','USDC','BNB','XRP','SOL','TRX','HYPE','ZEC'],re.findall(r'<option value="([A-Z]+)"',ana.t))
LI(ana,idioma='pt',moeda='USD'); W(ana,'Gaveta',opening='500'); LI(ana,idioma='pt',moeda='JPY'); W(ana,'Ienes',opening='1.500'); W(ana,'Ienes 2',opening='1,5'); ok('iene não tem centavos',ct_('Ienes')=='carteira:JPY:1500' and ct_('Ienes 2')=='',(ct_('Ienes'),ct_('Ienes 2')))
ok('trocar a moeda da pessoa não muda o que existe',ct_('Bolso')=='carteira:BRL:100050' and ct_('Gaveta')=='carteira:USD:50000' and sql("select group_concat(distinct currency) from gf_accounts where workspace_id=1")=='BRL')
bi,btc,usd,jpy=(ct_(x_,'id') for x_ in('Bolso','Cofre BTC','Gaveta','Ienes')); ver=lambda i:sql(f'select version from gf_accounts where id={i}')
W(ana,'Cofre',id=btc,version=ver(btc),cripto='',moeda='ETH',kind='corrente',currency='USD',opening='0,5'); ok('servidor não deixa mudar o tipo nem a moeda',ct_('Cofre')=='cripto:BTC:50000000',ct_('Cofre'))
W(ana,'Bolso',id=bi,version=ver(bi),cripto='1',moeda='BTC',opening='1000,50'); ok('física não vira cripto',ct_('Bolso')=='carteira:BRL:100050',ct_('Bolso'))
envia(ana,'conta.salvar',{'name':'Furo','id':btc,'version':ver(btc),'kind':'corrente','opening':'0','opening_date':'2025-01-01'},mw); ok('carteira não vira conta pelo outro formulário',ana.st==404 and ct_('Cofre')=='cripto:BTC:50000000',ana.st)
envia(ana,'conta.salvar',{'name':'Furo','kind':'cripto','opening':'0','opening_date':'2025-01-01'},mw); ok('conta não nasce como carteira',ct_('Furo')=='')
LI(ana,idioma='pt',moeda='BRL'); envia(ana,'conta.salvar',{'name':'Banco','kind':'corrente','opening':'5.000','opening_date':'2025-01-01'},mw); bk=ct_('Banco','id'); W(ana,'Banco 2',id=bk,version=ver(bk)); ok('conta não vira carteira',ana.st==404 and ct_('Banco')=='corrente:BRL:500000')
ana.get(CW); a_=c1(ana.t); ana.get(f'index.php?r=contas&e={mw}'); b_=c1(ana.t.split('<h2>')[0]); ok('contas e carteiras em páginas separadas','Cofre' in a_ and 'Bitcoin (BTC)' in a_ and 'BTC 0,50' in a_ and 'Banco' in b_ and 'Cofre' not in b_,(a_[:300],b_[-200:]))
for who,cl in(('estranho',xav),('editor de outro espaço',edu)): cl.csrf('index.php?r=seguranca'); st_=[cl.req('POST','index.php?r=carteira.salvar',{'e':mw,'name':'x','opening':'0','opening_date':'2025-01-01','_csrf':cl.csrf('index.php?r=seguranca')}).st,cl.req('GET',CW).st]; ok(f'{who} não alcança as carteiras',st_==[404,404],st_)
lia.csrf('index.php?r=seguranca'); ok('leitor vê e não cria carteira',lia.req('POST','index.php?r=carteira.salvar',{'e':1,'name':'x','opening':'0','opening_date':'2025-01-01','_csrf':lia.csrf('index.php?r=seguranca')}).st==403 and lia.get('index.php?r=carteiras&e=1').st==200 and 'carteira.salvar' not in lia.t)
c=C().req('GET',CW); ok('carteiras exigem login',c.st==303)
# lançamentos nas carteiras
al=lambda t_:cat(t_,mw); anota(ana,'despesa','Taxa de rede','0,00012345','2025-03-04','c'+btc,al('Diversos'),mw); anota(ana,'receita','Venda','0,1','2025-03-05','c'+btc,al('Outras receitas'),mw); anota(ana,'despesa','Lanche','12,30','2025-03-05','c'+usd,al('Alimentação'),mw); anota(ana,'despesa','Feira','200','2025-03-06','c'+bi,al('Alimentação'),mw)
ok('lança em carteira com 8 casas',D("select amount_cents from gf_entries where description='Taxa de rede'")==12345)
sl=lambda i:c1(ana.get(CW).t); s_=sl(0); ok('saldo de cada carteira na sua moeda','BTC 0,59987655' in s_ and 'US$ 487,70' in s_ and 'R$ 800,50' in s_ and 'JPY 1.500 ' in s_,s_[:900])
for v_,msg in(('1.234','dois jeitos'),('0,123456789','Informe um valor'),('0','maior que zero'),('999999999','alto demais'),('9'*40,'alto demais'),('1e5','Informe um valor')): anota(ana,'despesa','Ambíguo',v_,'2025-03-06','c'+btc,al('Diversos'),mw); ok('cripto recusa '+v_[:12],msg in ana.t and ana.st==422 and D("select count(*) from gf_entries where description='Ambíguo'")==0,(ana.st,c1(ana.t)[:300]))
anota(ana,'despesa','Pingo','0.005','2025-03-06','c'+btc,al('Diversos'),mw); ok('0.005 é lido como fração, não como 5',D("select amount_cents from gf_entries where description='Pingo'")==500000); sql("delete from gf_entries where description='Pingo'")
TR=lambda de,pa,v,v2=None,cl=ana,ws=None,**x:envia(cl,'lancamento.criar',{'type':'transferencia','description':'Troca','amount':v,'date':'2025-03-10','from':de,'to':pa,'paid':'1',**({'amount_to':v2} if v2 is not None else {}),**x},ws or mw); nt=lambda:sql("select concat(amount_cents,char(58),coalesce(to_amount_cents,'-')) from gf_entries where description='Troca' and deleted_at is null order by id desc limit 1")
TR(bk,btc,'1.000'); ok('entre moedas pede o valor que entra',nt()=='' and 'moedas diferentes' in ana.t and ana.st==422,ana.st); TR(bk,btc,'1.000','0'); ok('valor que entra não pode ser zero',nt()=='')
TR(bk,btc,'1.000','0,002'); ok('transferência entre moedas guarda os dois valores',nt()=='100000:200000',nt()); s_=sl(0); ok('entra o valor certo na carteira','BTC 0,60187655' in s_,s_[:600])
ana.get(f'index.php?r=mes&e={mw}&mes=2025-03'); t_=c1(ana.t); ok('mês mostra os dois valores','R$ 1.000,00 → BTC 0,002' in t_,t_[-900:])
TR(bk,bi,'10','99'); ok('na mesma moeda o segundo valor é ignorado',nt()=='1000:-',nt()); ti=sql("select max(id) from gf_entries where description='Troca'")
envia(ana,'lancamento.salvar',{'id':ti,'version':1,'description':'Troca','amount':'10','amount_to':'2','date':'2025-03-10','from':bk,'to':usd,'paid':'1'},mw); ok('editar para outra moeda grava o segundo valor',nt()=='1000:200',nt()); ana.get(f'index.php?r=lancamento&e={mw}&id={ti}'); ok('edição volta preenchida','name="amount_to"' in ana.t and 'value="2,00"' in ana.t)
envia(ana,'lancamento.salvar',{'id':ti,'version':2,'description':'Troca','amount':'10','amount_to':'2','date':'2025-03-10','from':bk,'to':bi,'paid':'1'},mw); ok('editar de volta tira o segundo valor',nt()=='1000:-',nt())
f_=fig(ana,'2025-03',mw); t_=ana.t.split('Outras moedas')[1].split('</table>')[0]; l_={r_.split(' (')[1][:3]:c1(r_) for r_ in t_.split('<tr>')[1:] if ' (' in r_}
ok('totais principais são só em reais',f_==[600050,0,20000,-100000,480050],f_); ok('outras moedas têm totais próprios',set(l_)=={'BTC','USD','JPY'} and 'BTC 0,50 BTC 0,10 BTC 0,00012345 BTC 0,60187655' in l_['BTC'] and 'US$ 500,00 US$ 0,00 US$ 12,30 US$ 487,70' in l_['USD'],l_)
RL=lambda q_='',r_='relatorios':ana.get(f'index.php?r={r_}&e={mw}&periodo=mes&mes=2025-03{q_}'); m_=c1(RL().t); ok('relatório abre em reais e não soma as outras','R$ 200,00' in m_ and 'US$' not in m_ and 'BTC 0' not in m_,m_[:600]); m_=c1(RL('&moeda=USD').t); ok('relatório em dólar','US$ 12,30' in m_ and 'R$ 200' not in m_); m_=c1(RL(f'&moeda=BRL&where=c{btc}').t); ok('filtrar a carteira leva à moeda dela','BTC 0,00012345' in m_ and 'R$ ' not in m_.replace('US$',''),m_[:600]); RL('&moeda=XYZ'); ok('moeda inválida no relatório volta à principal',ana.st==200 and 'R$ 200,00' in ana.t)
c_=RL('&moeda=BTC','relatorios.csv').t; ok('CSV traz a moeda',c_.count(';"BTC"')==2 and '"-0,00012345";"BTC"' in c_,c_); RL('&moeda=BTC','relatorios.pdf'); ok('PDF em cripto',ana.st==200 and ana.t.startswith('%PDF'))
ana.get(f'index.php?r=irpf&e={mw}&ano=2025'); m_=c1(ana.t); ok('IRPF separa o que não é real','sem conversão' in m_ and 'BTC 0,60187655' in m_ and 'Lanche' not in m_,m_[:900]); ana.get('index.php?r=irpf&e=1&ano=2025'); ok('IRPF sem outra moeda não muda','sem conversão' not in ana.t); ana.get(f'index.php?r=irpf.pdf&e={mw}&ano=2025'); ok('PDF do IRPF com moedas',ana.t.startswith('%PDF'))
# cartão, conta fixa, empréstimo e investimento em outra moeda
LI(ana,idioma='pt',moeda='USD'); envia(ana,'cartao.salvar',{'name':'Card US','closing_day':'10','due_day':'17','limit':'1000'},mw); ku=sql(f"select id from gf_cards where workspace_id={mw}"); LI(ana,idioma='pt',moeda='BRL'); envia(ana,'cartao.salvar',{'id':ku,'version':1,'name':'Card US','closing_day':'10','due_day':'17','limit':'2000','currency':'BRL'},mw); ok('cartão mantém a moeda',sql(f"select concat(currency,limit_cents) from gf_cards where id={ku}")=='USD200000')
anota(ana,'despesa','Assinatura','30','2025-03-05','k'+ku,al('Diversos'),mw,parts='3',amount_is='parcela'); pf=lambda de:envia(ana,'fatura.pagar',{'cartao':ku,'mes':'2025-03','from':de,'date':'2025-03-17','amount':'30'},mw,f'index.php?r=fatura&e={mw}&cartao={ku}&mes=2025-03')
pf(bi); ok('fatura em dólar não aceita conta em reais','Escolha uma conta nessa moeda' in ana.t and D(f"select count(*) from gf_entries where type='fatura' and workspace_id={mw}")==0,c1(ana.t)[:300]); ok('tela da fatura só oferece contas da mesma moeda',f'<option value="{usd}"' in ana.t and f'<option value="{bi}"' not in ana.t); pf(usd); ok('paga com a carteira da mesma moeda',D(f"select count(*) from gf_entries where type='fatura' and workspace_id={mw}")==1)
e1,v1=sql(f"select id,version from gf_entries where description='Assinatura' and part=1 and workspace_id={mw}").split('\t'); envia(ana,'cartao.salvar',{'name':'Card BR','closing_day':'10','due_day':'17','limit':''},mw); kb=sql(f"select id from gf_cards where name='Card BR'"); envia(ana,'lancamento.salvar',{'id':e1,'version':v1,'description':'Assinatura','amount':'150','date':'2025-03-05','where':'k'+kb,'category':al('Diversos'),'scope':'proximas'},mw); ok('mudar a moeda de várias parcelas é recusado','Altere só esta parcela' in ana.t and D(f"select count(*) from gf_entries where description='Assinatura' and card_id={ku} and amount_cents=3000")==3)
envia(ana,'fixa.salvar',{'type':'despesa','description':'Nuvem','amount':'9,99','day':'1','where':'c'+usd,'category':al('Diversos'),'start':MES},mw); ana.get(f'index.php?r=fixas&e={mw}'); ok('conta fixa na moeda da carteira','US$ 9,99' in ana.t)
envia(ana,'emprestimo.criar',{'direction':'fornecido','name':'Bia','amount':'0,01','date':'2025-04-01','from':btc,'note':''},mw); lb=sql(f"select id from gf_loans where workspace_id={mw}"); ok('empréstimo segue a moeda da carteira',sql(f"select currency from gf_loans where id={lb}")=='BTC'); mv=lambda **x:envia(ana,'emprestimo.movimento',{'id':lb,'move':'pagamento','amount':'0,004','date':'2025-04-02','interest':'',**x},mw); mv(**{'from':bi}); ok('empréstimo recusa conta de outra moeda','está em BRL' in ana.t,c1(ana.t)[:300]); mv(**{'from':btc}); ok('falta na moeda certa','BTC 0,006' in ana.t,c1(ana.t)[:300])
envia(ana,'investimento.salvar',{'name':'Tesouro','kind':'renda_fixa','owner':''},mw); LI(ana,idioma='pt',moeda='USD'); envia(ana,'investimento.salvar',{'name':'ETF','kind':'acoes','owner':''},mw); iu=sql("select id from gf_investments where name='ETF'"); im=lambda de,v:envia(ana,'investimento.movimento',{'id':iu,'move':'aplicacao','amount':v,'date':'2025-04-03','from':de},mw); im(bi,'10'); ok('investimento recusa conta de outra moeda','está em BRL' in ana.t); im(usd,'100'); envia(ana,'investimento.valor',{'id':iu,'amount':'110','date':'2025-04-04'},mw); it_=sql("select id from gf_investments where name='Tesouro'"); envia(ana,'investimento.valor',{'id':it_,'amount':'50','date':'2025-04-04'},mw); ana.get(f'index.php?r=investimentos&e={mw}'); m_=c1(ana.t); ok('investimentos somam por moeda','US$ 110,00' in m_ and 'R$ 50,00' in m_ and '160,00' not in m_,m_[:500]); LI(ana,idioma='pt',moeda='BRL')
ar=lambda i:envia(ana,'cadastro.arquivar',{'what':'conta','id':i,'version':ver(i),'toggle':'1'},mw,CW); ar(jpy); ok('carteira com saldo não arquiva','não está zerado' in ana.t and '<h1>Carteiras' in ana.t); W(ana,'Ienes',id=jpy,version=ver(jpy),opening='0'); ar(jpy); ok('carteira zerada arquiva',ct_('Ienes','archived')=='1')
for r_ in('mes','lancamento.novo','lancamento.novo&tipo=transferencia','contas','carteiras','cartoes','fixas','emprestimos','investimentos','relatorios','irpf',f'emprestimo&id={lb}',f'investimento&id={iu}',f'carteiras&editar={btc}'):
    ana.get(f'index.php?r={r_}&e={mw}'); ok('tela abre com várias moedas: '+r_,ana.st==200,ana.st)
# backup com moedas
retrato=lambda w_:sql(f"select a.name,a.kind,a.currency,a.opening_cents from gf_accounts a where workspace_id={w_} order by name;select type,description,amount_cents,to_amount_cents from gf_entries where workspace_id={w_} and deleted_at is null order by id;select name,currency from gf_cards where workspace_id={w_} order by name;select name,currency from gf_loans where workspace_id={w_};select name,currency from gf_investments where workspace_id={w_} order by name"); ana.post('administracao.backup-agora',{},'index.php?r=administracao'); bm=sql(f'select max(id) from gf_backups where workspace_id={mw}')
ana.post('backup.restaurar',{'e':mw,'id':bm,'current':PW[A],'phrase':'restaurar backup'},f'index.php?r=restaurar&e={mw}&id={bm}'); rw2=sql('select max(id) from gf_workspaces'); ok('backup com moedas volta igual',rw2!=mw and retrato(rw2)==retrato(mw)!='',c1(ana.t)[:300]); unlock()
def velho(d_):
    for t_ in('gf_accounts','gf_cards','gf_loans','gf_investments'): [x_.pop('currency') for x_ in d_['tables'][t_]]
    [x_.pop('to_amount_cents') for x_ in d_['tables']['gf_entries']]
m=rest(ana,forge(velho)); ok('backup de antes da 0.8.0 volta em reais',m and sql(f"select group_concat(distinct currency) from gf_accounts where workspace_id={m.group(1)}")=='BRL',c1(ana.t)[:300]); unlock()
def tr_(d_): next(x_ for x_ in d_['tables']['gf_entries'] if x_['type']=='transferencia').update(to_amount_cents=5)
def cr_(d_): d_['tables']['gf_accounts'][0].update(kind='cripto')
def mo_(d_): d_['tables']['gf_accounts'][0].update(currency='XYZ')
def mi_(d_): next(x_ for x_ in d_['tables']['gf_accounts'] if x_['id']==next(y_['account_id'] for y_ in d_['tables']['gf_entries'] if y_['type']=='transferencia')).update(currency='USD')
def li_(d_): d_['tables']['gf_accounts'][0].update(currency=['BRL'])
for nome,fn in(('com valor extra na mesma moeda',tr_),('com cripto em reais',cr_),('com moeda inventada',mo_),('que mistura moedas',mi_),('com moeda em lista',li_)): n0=nws(); ok('restauração recusa arquivo '+nome,rest(ana,forge(fn)) is None and nws()==n0 and ana.st==200,(ana.st,c1(ana.t)[:200])); unlock()
# ---------- custo de aquisição das criptos
ana.post('espaco.criar',{'name':'Custos','kind':'casa'},'index.php'); mw0,mw=mw,sql("select max(id) from gf_workspaces"); CW=f'index.php?r=carteiras&e={mw}'; al=lambda t_:cat(t_,mw); LI(ana,idioma='pt',moeda='BRL')
OD='2024-01-01'; envia(ana,'conta.salvar',{'name':'Banco','kind':'corrente','opening':'200.000','opening_date':OD},mw); LI(ana,idioma='pt',moeda='USD'); W(ana,'Dólar',opening='500',opening_date=OD,opening_cost='99'); LI(ana,idioma='pt',moeda='BRL')
W(ana,'Fria',cripto='1',moeda='BTC',opening='1',opening_date=OD,opening_cost='50.000'); W(ana,'Quente',cripto='1',moeda='BTC',opening='0',opening_date=OD); W(ana,'Tether',cripto='1',moeda='USDT',opening='0',opening_date=OD)
bk,us,fr,qt,te=(ct_(x_,'id') for x_ in('Banco','Dólar','Fria','Quente','Tether')); oc=lambda i:sql(f"select coalesce(opening_cost_cents,'-') from gf_accounts where id={i}")
ok('custo do saldo inicial só em carteira de cripto',(oc(fr),oc(us),oc(qt))==('5000000','-','-'),(oc(fr),oc(us),oc(qt)))
W(ana,'Fria',id=fr,version=ver(fr),opening='1',opening_date=OD,opening_cost='-5'); ok('custo negativo é recusado',oc(fr)=='5000000' and 'Informe um valor' in ana.t)
def tr2(desc,data,de,pa,v,v2=None,cost=None,**x): return envia(ana,'lancamento.criar',{'type':'transferencia','description':desc,'amount':v,'date':data,'from':de,'to':pa,'paid':'1',**({'amount_to':v2} if v2 else {}),**({'cost':cost} if cost is not None else {}),**x},mw)
def cus(cur='BTC'):
    ana.get(f'index.php?r=cripto&e={mw}&moeda={cur}'); m_=re.findall(r'<strong>(?:[A-Z]+|R\$) ([\d.,]+)</strong>',ana.t); return (m_[0],m_[1],int((re.search(r'informado: (\d+)',ana.t) or [0,0])[1])) if len(m_)>1 else (ana.st,ana.t[:200])
gc=lambda d_:sql(f"select coalesce(cost_cents,'-') from gf_entries where workspace_id={mw} and description='{d_}'")
ok('custo do saldo inicial aparece',cus()==('1,00','50.000,00',0),cus())
tr2('Compra','2024-02-01',bk,fr,'60.000','1'); ok('compra em reais custa o que saiu',gc('Compra')=='-' and cus()==('2,00','110.000,00',0),cus())
tr2('Guardar','2024-03-01',fr,qt,'0,5',cost='999'); ok('entre carteiras da mesma cripto o custo não muda',gc('Guardar')=='-' and cus()==('2,00','110.000,00',0),cus()); h_=c1(ana.t); ok('custo dividido pelo saldo de cada carteira','Fria BTC 1,50 R$ 82.500,00' in h_ and 'Quente BTC 0,50 R$ 27.500,00' in h_ and 'custo médio de R$ 55.000,00 por BTC' in h_,h_[-900:])
anota(ana,'despesa','Gasto','0,5','2024-04-01','c'+fr,al('Diversos'),mw,cost='7'); ok('saída leva o custo médio e não aceita custo',gc('Gasto')=='-' and cus()==('1,50','82.500,00',0),cus())
tr2('Permuta','2024-05-01',qt,te,'0,5','20000','100.000'); ok('troca por outra cripto: sai pelo médio e entra pelo informado',cus()==('1,00','55.000,00',0) and cus('USDT')==('20.000,00','100.000,00',0),(cus(),cus('USDT')))
tr2('Em dólar','2025-01-10',us,te,'100','100'); ok('compra em outra moeda sem custo fica apontada',cus('USDT')==('20.100,00','100.000,00',1) and 'sem custo' in ana.t,cus('USDT')); ana.get(CW); ok('carteiras mostram custo e o que falta','incompleto' in ana.t and 'R$ 55.000,00' in ana.t and ana.t.count('incompleto')==1,ana.t.count('incompleto'))
eid=lambda d_:sql(f"select concat(id,char(58),version) from gf_entries where workspace_id={mw} and description='{d_}'").split(':'); CP=lambda c_='USDT':f'index.php?r=cripto&e={mw}&moeda={c_}'
def sc(desc,v,cl=ana,ver_=None,page=None): i_,v_=eid(desc); return envia(cl,'custo.salvar',{'id':i_,'version':ver_ or v_,'cost':v},mw,page or CP())
sc('Em dólar','550,10'); ok('informa o custo depois',gc('Em dólar')=='55010' and cus('USDT')==('20.100,00','100.550,10',0),cus('USDT')); sc('Em dólar','1',ver_='1'); ok('custo não atropela alteração de outra pessoa',gc('Em dólar')=='55010' and 'Outra pessoa' in ana.t); sc('Em dólar','abc'); ok('custo inválido volta ao formulário',gc('Em dólar')=='55010' and 'name="cost"' in ana.t and 'Informe um valor' in ana.t)
sc('Em dólar',''); ok('custo pode ser apagado',gc('Em dólar')=='-'); sc('Em dólar','550,10')
sc('Guardar','5'); ok('não há custo em transferência entre carteiras',ana.st==404 and gc('Guardar')=='-',ana.st)
for who,cl in(('estranho',xav),('editor de outro espaço',edu)): tk=cl.csrf('index.php?r=seguranca'); st_=[cl.req('POST','index.php?r=custo.salvar',{'e':mw,'id':eid('Em dólar')[0],'version':eid('Em dólar')[1],'cost':'1','_csrf':tk}).st,cl.req('GET',CP()).st]; ok(f'{who} não alcança o custo',st_==[404,404] and gc('Em dólar')=='55010',st_)
sql(f"insert into gf_members select {mw},user_id,'leitor',utc_timestamp() from gf_members where workspace_id=1 and user_id={uid[L]}"); st_=lia.req('POST','index.php?r=custo.salvar',{'e':mw,'id':eid('Em dólar')[0],'version':eid('Em dólar')[1],'cost':'1','_csrf':lia.csrf('index.php?r=seguranca')}).st; lia.get(CP()); ok('leitor vê o custo e não muda',st_==403 and lia.st==200 and 'R$ 100.550,10' in lia.t and 'custo=' not in lia.t and gc('Em dólar')=='55010',(st_,lia.st))
c=C().req('GET',CP()); ok('custo exige login',c.st==303); ana.get(CP('DOGE')); ok('cripto fora do espaço não abre',ana.st==404)
anota(ana,'receita','Prêmio','0,1','2025-02-01','c'+fr,al('Outras receitas'),mw,cost='0'); ok('custo zero é diferente de vazio',gc('Prêmio')=='0' and cus()==('1,10','55.000,00',0),cus()); tr2('Com taxa','2025-02-02',bk,fr,'1.000','0,01','1.010'); ok('custo informado vale mais que o valor que saiu',cus()==('1,11','56.010,00',0),cus())
ana.get(f"index.php?r=lancamento&e={mw}&id={eid('Com taxa')[0]}"); ok('edição mostra o custo','value="1.010,00"' in ana.t); i_,v_=eid('Com taxa'); envia(ana,'lancamento.salvar',{'id':i_,'version':v_,'description':'Com taxa','amount':'1.000','date':'2025-02-02','from':bk,'to':us,'amount_to':'180','cost':'1.010','paid':'1'},mw); ok('custo some quando deixa de entrar cripto',gc('Com taxa')=='-' and cus()==('1,10','55.000,00',0),cus())
anota(ana,'receita','Prevista','1','2030-01-01','c'+fr,al('Outras receitas'),mw,cost='9'); ok('o que ainda não aconteceu fica fora',cus()==('1,10','55.000,00',0),cus())
envia(ana,'emprestimo.criar',{'direction':'fornecido','name':'Bia','amount':'0,1','date':'2025-03-01','from':fr,'note':''},mw); l_=sql(f"select id from gf_loans where workspace_id={mw}"); x_=cus(); ok('emprestar não é vender',x_==('1,10','55.000,00',0) and 'Empréstimo para Bia</td><td class="num">BTC 0,10' in ana.t,x_)
envia(ana,'emprestimo.movimento',{'id':l_,'move':'pagamento','amount':'0,11','interest':'0,01','date':'2025-03-02','from':fr},mw); ok('na volta só os juros são entrada',cus()==('1,11','55.000,00',1),cus()); sc('Pagamento de Bia','4.000',page=CP('BTC')); ok('custo dos juros informado depois',cus()==('1,11','59.000,00',0),cus())
tr2('Venda total','2025-04-01',fr,bk,'1,11','700.000'); ok('zerado o saldo, o custo zera',cus()==('0,00','0,00',0),cus()); tr2('Recompra','2025-04-01',bk,fr,'300','0,00000003'); ok('frações mínimas',cus()==('0,00000003','300,00',0),cus()); tr2('Pó','2025-04-02',fr,qt,'0,00000001'); h_=(cus(),c1(ana.t))[1]; ok('divisão entre carteiras fecha com o total','R$ 200,00' in h_ and 'R$ 100,00' in h_)
anota(ana,'despesa','Fora de ordem','0,00000005','2025-04-03','c'+fr,al('Diversos'),mw); tr2('Cobre','2025-04-03',bk,fr,'400','0,00000004'); ok('saída lançada antes da compra é coberta',cus()==('0,00000002','200,00',0),cus())
# 2024 fecha com 1 BTC a 55.000 e 20.000 USDT a 100.000
ana.get(f'index.php?r=irpf&e={mw}&ano=2024'); m_=c1(ana.t.split('<h2>Criptomoedas')[1]); ok('IRPF traz o custo em reais e o código','08-01 Fria BTC 1,00 R$ 0,00 R$ 55.000,00' in m_ and '08-01 Total de Bitcoin (BTC) BTC 1,00 R$ 0,00 R$ 55.000,00' in m_ and '08-03 Tether USDT 20.000,00 R$ 0,00 R$ 100.000,00' in m_,m_[:900])
ana.get(f'index.php?r=irpf&e={mw}&ano=2025'); m_=c1(ana.t.split('<h2>Criptomoedas')[1]); ok('IRPF traz o ano anterior','R$ 55.000,00 R$ 200,00' in m_ and 'R$ 100.000,00 R$ 100.550,10' in m_,m_[:900]); ana.get(f'index.php?r=irpf.pdf&e={mw}&ano=2024'); ok('PDF do IRPF com custo',ana.st==200 and ana.t.startswith('%PDF'))
ana.get('index.php?r=irpf&e=1&ano=2025'); ok('IRPF sem cripto não tem a tabela','<h2>Criptomoedas' not in ana.t)
for q_ in(f'lancamento.novo&e={mw}&tipo=receita',f'lancamento.novo&e={mw}&tipo=transferencia'): ana.get('index.php?r='+q_); ok('lançamento pede o custo: '+q_[-13:],'name="cost"' in ana.t)
ana.get(f'index.php?r=lancamento.novo&e={mw}&tipo=despesa'); ok('despesa não pede custo','name="cost"' not in ana.t); ana.get('index.php?r=lancamento.novo&e=1&tipo=receita'); ok('espaço sem cripto não pede custo','name="cost"' not in ana.t)
# vendas do mês e cotação
gv=lambda d_:sql(f"select coalesce(sale_cents,'-') from gf_entries where workspace_id={mw} and description='{d_}'"); VP=lambda a_:f'index.php?r=vendas&e={mw}&ano={a_}'; vm=lambda a_:c1(ana.get(VP(a_)).t)
m_=vm(2024); ok('despesa em cripto fica sem valor até informar','Abril de 2024 R$ 0,00 Dentro do limite, faltam R$ 35.000,00 sem valor: 1' in m_ and 'Gasto sem valor' in m_,m_[-1500:]); ok('troca vale o custo da cripto que entrou','Maio de 2024 R$ 100.000,00 Passou do limite em R$ 65.000,00' in m_ and 'Guardar' not in m_ and 'Compra' not in m_)
sc('Gasto','35.000',page=CP('BTC')); m_=vm(2024); ok('no limite exato ainda é isento',gv('Gasto')=='3500000' and gc('Gasto')=='-' and 'Abril de 2024 R$ 35.000,00 Dentro do limite, faltam R$ 0,00' in m_,(gv('Gasto'),m_[-900:])); sc('Gasto','35.000,01',page=CP('BTC')); ok('um centavo acima passa','Passou do limite em R$ 0,01' in vm(2024)); ok('valor da venda não mexe no custo',cus()==('0,00000002','200,00',0),cus())
m_=vm(2025); ok('venda para conta em reais usa o que entrou','Venda total' in m_ and 'R$ 700.000,00 Passou do limite em R$ 665.000,00' in m_ and 'Bia' not in m_,m_[-1200:])
tr2('Venda em dólar','2025-05-05',te,us,'100','100',sale='560'); ok('venda em outra moeda guarda o valor em reais',gv('Venda em dólar')=='56000' and gc('Venda em dólar')=='-' and 'Maio de 2025 R$ 560,00' in vm(2025)); i_,v_=eid('Venda em dólar'); ana.get(f'index.php?r=lancamento&e={mw}&id={i_}'); ok('edição mostra o valor da venda',re.search(r'name="sale"[^>]*value="560,00"',ana.t))
envia(ana,'lancamento.salvar',{'id':i_,'version':v_,'description':'Venda em dólar','amount':'100','date':'2025-05-05','from':us,'to':te,'amount_to':'100','sale':'560','cost':'550','paid':'1'},mw); ok('invertida, vira compra com custo',(gv('Venda em dólar'),gc('Venda em dólar'))==('-','55000'),(gv('Venda em dólar'),gc('Venda em dólar')))
tr2('Venda em dólar 2','2025-05-06',te,us,'50','50'); ok('venda sem valor é apontada','sem valor: 1' in vm(2025)); lia.get(VP(2025)); ok('leitor vê as vendas e não muda',lia.st==200 and 'r=ajuda&amp;de=vendas' in lia.t and 'custo=' not in lia.t); xav.get(VP(2025)); ok('estranho não vê as vendas',xav.st==404); ana.get('index.php?r=vendas&e=1'); ok('espaço sem cripto não tem a página',ana.st==404)
qr=lambda:sql("select count(*) from gf_quotes"); ok('cotação foi buscada e guardada',D('select count(*) from gf_quotes')==13 and {q_[0] for q_ in QH}=={'kraken','coinbase'},(qr(),len(QH))); ok('ignora moeda desconhecida e número inválido',sql("select group_concat(code order by code) from gf_quotes")=='BNB,BRL,BTC,ETH,EUR,HYPE,JPY,SOL,TRX,USDC,USDT,XRP,ZEC',sql("select group_concat(code order by code) from gf_quotes"))
ok('nada do usuário vai para o serviço',all(set(h_)<={'Host','Accept','User-Agent','Accept-Encoding','Connection'} and h_['User-Agent']=='gerenciador-financeiro' for _,h_ in QH),QH[:1]); q0=len(QH); ana.get(CW); ana.get(CP('BTC')); ok('não busca de novo dentro da hora',len(QH)==q0,(q0,len(QH)))
W(ana,'Bitcoins',cripto='1',moeda='BTC',opening='2',opening_date=OD,opening_cost='1'); snapc=lambda:sql(f'select id,version,cost_cents,sale_cents,amount_cents from gf_entries where workspace_id={mw} order by id;select id,version,opening_cents,opening_cost_cents from gf_accounts where workspace_id={mw}'); c0=snapc(); m_=c1(ana.get(CW).t); ok('valor atual em reais, com a Kraken na frente','Bitcoins Criptomoeda Bitcoin (BTC) BTC 2,00 R$ 550.000,00' in m_ and 'Bitcoin (BTC) R$ 275.000,00' in m_ and 'Cotação de' in m_,m_[-2500:]); 
LI(ana,idioma='pt',moeda='EUR'); ok('valor atual em euro','BTC 2,00 € 90.000,00' in c1(ana.get(CW).t)); LI(ana,idioma='pt',moeda='JPY'); ok('valor atual em iene, sem centavos','BTC 2,00 JPY 16.000.000 ' in c1(ana.get(CW).t)); LI(ana,idioma='pt',moeda='USD'); ok('valor atual em dólar','BTC 2,00 US$ 100.000,00' in c1(ana.get(CW).t)); LI(ana,idioma='pt',moeda='KPW'); m_=c1(ana.get(CW).t); ok('moeda sem câmbio aparece em dólar, com aviso','BTC 2,00 US$ 100.000,00' in m_ and 'Não há câmbio para' in m_); LI(ana,idioma='pt',moeda='BRL')
velha=lambda s_:sql(f"update gf_quotes set updated_at=utc_timestamp()-interval {s_} second;update gf_settings set v='2020-01-01 00:00:00' where k='cotacao_tentada_em'"); sv=dict(QT)
velha(3500); q0=len(QH); ana.get(CW); ok('com 58 minutos ainda não busca',len(QH)==q0); velha(3700); KR2=json.loads(json.dumps(QT['kraken'])); KR2['result']['XXBTZUSD']['c'][0]='60000'; QT['kraken']=KR2; m_=c1(ana.get(CW).t); ok('passada uma hora, a tela já vem com a cotação nova','R$ 660.000,00' in m_ and len(QH)==q0+2,(len(QH)-q0,))
QT['kraken']=None; velha(3700); m_=c1(ana.get(CW).t); ok('sem a Kraken, vale o preço da Coinbase','R$ 1.100.000,00' in m_,m_[-1500:])
for nome_,v1_,v2_ in(('fora do ar',None,None),('resposta que não é JSON',b'<html>erro</html>',b'{"data":'),('estrutura trocada',{'result':'x'},{'data':{'rates':'x'}}),('lista no lugar do preço',{'result':{'XXBTZUSD':{'c':'5'},'SOLUSD':7}},[1,2]),('resposta gigante',b'9'*3000000,b'['*3000000)):
    QT['kraken'],QT['coinbase']=v1_,v2_; velha(9000); m_=c1(ana.get(CW).t); ok('página abre com o serviço com problema: '+nome_,ana.st==200 and 'R$ 1.100.000,00' in m_ and 'Não foi possível atualizar' in m_,(ana.st,m_[-1200:])); q0=len(QH); ana.get(CW); ok('e não insiste logo em seguida: '+nome_,len(QH)==q0)
sql('delete from gf_quotes'); m_=c1(ana.get(CW).t); ok('sem nenhuma cotação a página avisa',ana.st==200 and 'Ainda não há cotação' in m_); ana.get(CP('BTC')); ok('página do custo abre sem cotação',ana.st==200); QT.update(sv)
sql("update gf_settings set v='2020-01-01 00:00:00' where k='cotacao_tentada_em'"); q0=len(QH); cs=[]
for i in range(8): z=C();z.ck=dict([ana,lia][i%2].ck);cs.append(z)
with ThreadPoolExecutor(8) as p: st=list(p.map(lambda z:z.req('GET',CW).st,cs))
ok('8 acessos ao mesmo tempo fazem uma busca só',set(st)=={200} and len(QH)==q0+2,(st,len(QH)-q0)); velha(3700); q0=len(QH); C().req('GET',CR); ok('agendamento do cPanel também atualiza',len(QH)==q0+2 and D('select count(*) from gf_quotes where updated_at>utc_timestamp()-interval 60 second')==13,len(QH)-q0)
ok('cotação não muda lançamentos nem custos',snapc()==c0)
rc=lambda w_:sql(f"select name,opening_cost_cents from gf_accounts where workspace_id={w_} order by name;select description,cost_cents,sale_cents from gf_entries where workspace_id={w_} and deleted_at is null order by id"); ana.post('administracao.backup-agora',{},'index.php?r=administracao'); bm=sql(f'select max(id) from gf_backups where workspace_id={mw}')
ana.post('backup.restaurar',{'e':mw,'id':bm,'current':PW[A],'phrase':'restaurar backup'},f'index.php?r=restaurar&e={mw}&id={bm}'); rw2=sql('select max(id) from gf_workspaces'); ok('backup guarda os custos',rw2!=mw and rc(rw2)==rc(mw) and '55010' in rc(mw),c1(ana.t)[:300]); unlock()
def cd_(d_): next(x_ for x_ in d_['tables']['gf_entries'] if x_['type']=='despesa').update(cost_cents=5)
def cv_(d_): next(x_ for x_ in d_['tables']['gf_entries'] if x_['type']=='despesa').update(sale_cents=5)
def cx_(d_): next(x_ for x_ in d_['tables']['gf_entries'] if x_['type']=='receita').update(cost_cents=5)
def ca_(d_): d_['tables']['gf_accounts'][0].update(opening_cost_cents=5)
def s8_(d_): [(x_.pop('cost_cents'),x_.pop('sale_cents')) for x_ in d_['tables']['gf_entries']]; [x_.pop('opening_cost_cents') for x_ in d_['tables']['gf_accounts']]
for nome,fn in(('com custo em despesa',cd_),('com venda em despesa em reais',cv_),('com custo em receita em reais',cx_),('com custo inicial em conta',ca_)): n0=nws(); ok('restauração recusa arquivo '+nome,rest(ana,forge(fn)) is None and nws()==n0 and ana.st==200,(ana.st,c1(ana.t)[:200])); unlock()
ok('backup da 0.8.0, sem custo, é aceito',rest(ana,forge(s8_)),c1(ana.t)[:300]); unlock()
import random; rg=random.Random(8); cs_=[(a_,rg.randint(0,b_),b_) for a_,b_ in((rg.randint(0,10**rg.randint(1,18)),rg.randint(1,10**rg.randint(1,18))) for _ in range(400))]
r=sh(PHP,'php','-r',"require '%sapp/vendor/autoload.php';foreach(json_decode($argv[1]) as [$a,$b,$c])echo Gf\\CoinCost::share($a,$b,$c),' ';"%ROOT,json.dumps(cs_)).stdout.split(); ok('divisão do custo é exata com números grandes',[int(x_) for x_ in r]==[(a_*b_*2+c_)//(2*c_) for a_,b_,c_ in cs_])
mw=mw0
r=sh(PHP,'php','-r',"require '%sapp/vendor/autoload.php';foreach([['pt','KWD','1.234'],['pt','KWD','1.234,5'],['pt','BTC','1,234'],['pt','BTC','1.2345'],['en','BTC','1,234'],['en','BTC','1.234'],['pt','BTC','1.234.567'],['pt','BRL','0.005'],['pt','VND','1.234'],['pt','VND','1.234,00'],['pt','USD','US$ 5'],['pt','BTC','btc 0,5'],['pt','BRL','12345678901']] as [$l,$c,$v]){Gf\\Lang::use($l);try{echo Gf\\Money::parse($v,$c),' ';}catch(Gf\\UserError){echo '- ';}}"%ROOT).stdout.split()
ok('leitura de valores por moeda',r==['-','1234500','123400000','123450000','-','123400000','123456700000000','-','1234','-','500','50000000','1234567890100'],r)
r=sh(PHP,'php','-r',"require '%sapp/vendor/autoload.php';foreach(['pt','en'] as $l){Gf\\Lang::use($l);foreach([['BRL',-123456],['JPY',1500],['KWD',1234500],['BTC',1],['BTC',-150000000],['EUR',5],['BTC',0]] as [$c,$v])echo Gf\\Money::format($v,$c),'|';}"%ROOT).stdout; ok('escrita de valores por moeda',r=='R$ -1.234,56|JPY 1.500|KWD 1.234,500|BTC 0,00000001|BTC -1,50|€ 0,05|BTC 0,00|R$ -1,234.56|JPY 1,500|KWD 1,234.500|BTC 0.00000001|BTC -1.50|€ 0.05|BTC 0.00|',r)
unlock()
# ---------- vale-alimentação
unlock(); LI(ana,idioma='pt',moeda='BRL'); ana.post('espaco.criar',{'name':'Vales','kind':'casa'},'index.php'); vw=sql("select max(id) from gf_workspaces"); cv=lambda n_:cat(n_,vw); KP=f'index.php?r=cartoes&e={vw}'
envia(ana,'conta.salvar',{'name':'Banco V','kind':'corrente','opening':'1.000','opening_date':addm(MES,-3)+'-01'},vw); vb=sql(f"select id from gf_accounts where workspace_id={vw}")
def dia(m_,d_): y_,q_=map(int,m_.split('-')); return f'{m_}-{min(d_,calendar.monthrange(y_,q_)[1]):02d}'
VS=lambda cl=ana,ws=None,**f:envia(cl,'vale.salvar',{'name':'Vale Ana','amount':'600','day':'31','opening':'50','opening_date':addm(MES,-3)+'-01',**f},ws or vw,KP)
for nome,x_ in(('sem valor',{'amount':''}),('com valor zero',{'amount':'0'}),('com valor negativo',{'amount':'-5'}),('com dia 0',{'day':'0'}),('com dia 32',{'day':'32'}),('de 3 anos atrás',{'opening_date':addm(MES,-36)+'-01'}),('sem data',{'opening_date':''}),('com nome de outra conta',{'name':'Banco V'})): VS(**x_); ok('recusa vale '+nome,sql(f"select count(*) from gf_accounts where workspace_id={vw}")=='1' and sql(f"select count(*) from gf_recurring where workspace_id={vw}")=='0' and 'Novo vale-alimentação' in ana.t,c1(ana.t)[:300])
VS(); va=sql(f"select id from gf_accounts where workspace_id={vw} and kind='vale'"); vr=sql(f"select id from gf_recurring where workspace_id={vw}"); vd=lambda:sql(f"select concat(date,char(58),amount_cents,char(58),paid) from gf_entries where recurring_id={vr} and deleted_at is null order by date").split()
esp=[f'{dia(addm(MES,k_),31)}:60000:{int(dia(addm(MES,k_),31)<=str(HOJE))}' for k_ in range(-3,2)]
ok('vale deposita sozinho, no último dia do mês curto, e só o que já caiu conta',va and vd()==esp,(vd(),esp)); vs_=lambda:int(re.sub(r'\D','',re.search(r'Vale Ana.*?class="num( neg)?">([^<]+)</td>\s*<td class="acts',ana.get(KP).t,re.S).group(2))); caiu=sum(int(x_.split(':')[1]) for x_ in esp if x_.endswith(':1')); ok('saldo do vale na página Cartões',vs_()==5000+caiu,vs_())
ok('vale não aparece em Contas nem em Carteiras nem em Contas fixas',all('Vale Ana' not in (x_:=ana.get(f'index.php?r={r_}&e={vw}').t.split('<form method="post" action="index.php?r='+q_)[0]) and 'Depósito do vale' not in x_ for r_,q_ in(('contas','conta.salvar'),('carteiras','carteira.salvar'),('fixas','fixa.salvar'))))
anota(ana,'despesa','Feira do vale','120,50',addm(MES,-2)+'-10','c'+va,cv('Alimentação'),vw); ok('compra desconta do vale',vs_()==5000+caiu-12050 and sql("select invoice_month is null and paid=1 from gf_entries where description='Feira do vale'")=='1',vs_())
anota(ana,'despesa','Compra futura','10',addm(MES,2)+'-10','c'+va,cv('Alimentação'),vw); ok('compra futura ainda não desconta',vs_()==5000+caiu-12050)
m2=addm(MES,-2); f_=fig(ana,m2,vw); ok('vale fica fora dos totais do mês',f_==[100000,0,0,100000],f_); t_=c1(ana.t.split('Vale-alimentação</h2>')[1].split('</table>')[0]); ok('mês mostra o vale em separado','R$ 650,00 R$ 600,00 R$ 120,50 R$ 1.129,50' in t_,t_)
f_=fig(ana,m2+'&conta='+va,vw); ok('filtrar o vale mostra os números dele',f_==[65000,60000,12050,112950] and 'Vale-alimentação</h2>' not in ana.t,f_)
RV=lambda r_='relatorios',**q:rep(ana,vw,r_,periodo='mes',mes=m2,**q); g=rv(RV().t); ok('relatório inclui o vale e avisa',cent(g['Receitas'])==60000 and cent(g['Despesas'])==12050 and 'Inclui o vale-alimentação' in ana.t,g); ok('relatório filtra o vale','Feira do vale' in RV(where='c'+va).t and 'Feira do vale' not in RV(where='c'+vb).t); ok('CSV e PDF com vale','Depósito do vale' in RV('relatorios.csv').t and RV('relatorios.pdf').t.startswith('%PDF'))
yv=addm(MES,-3)[:4]; ana.get(f'index.php?r=irpf&e={vw}&ano={yv}'); t_=c1(ana.t); ok('IRPF não soma o vale como receita nem como bem','Nenhuma receita em '+yv in t_ and 'Vale Ana' not in t_ and 'Depósitos de vale-alimentação no ano' in t_,t_[:900]); ana.get(f'index.php?r=irpf.pdf&e={vw}&ano={yv}'); ok('PDF do IRPF com vale',ana.t.startswith('%PDF'))
# o que o vale não faz
nv=lambda:sql(f"select count(*) from gf_entries where workspace_id={vw}"); n0=nv()
for a_,b_ in((vb,va),(va,vb)): envia(ana,'lancamento.criar',{'type':'transferencia','description':'t','amount':'1','date':str(HOJE),'from':a_,'to':b_,'paid':'1'},vw); ok('vale não faz nem recebe transferência',nv()==n0 and ana.st==422)
ok('transferência não oferece o vale','Vale Ana' not in ana.get(f'index.php?r=lancamento.novo&e={vw}&tipo=transferencia').t and 'Vale Ana' in ana.get(f'index.php?r=lancamento.novo&e={vw}').t)
envia(ana,'emprestimo.criar',{'direction':'fornecido','name':'Z','amount':'1','date':str(HOJE),'from':va,'note':''},vw); ok('empréstimo não usa o vale',nv()==n0 and 'Vale Ana' not in ana.get(f'index.php?r=emprestimos&e={vw}').t)
envia(ana,'cartao.salvar',{'name':'Card V','closing_day':'10','due_day':'17','limit':''},vw); kv=sql(f"select id from gf_cards where workspace_id={vw}"); anota(ana,'despesa','No cartão','10',m2+'-01','k'+kv,cv('Diversos'),vw); n0=nv(); envia(ana,'fatura.pagar',{'cartao':kv,'mes':m2,'from':va,'date':str(HOJE),'amount':'10'},vw); ok('vale não paga fatura',nv()==n0)
envia(ana,'fixa.salvar',{'type':'receita','description':'extra','amount':'1','day':'1','where':'c'+va,'category':cv('Salário'),'start':MES},vw); ok('receita fixa não entra no vale por Contas fixas',sql(f"select count(*) from gf_recurring where workspace_id={vw}")=='1')
rv0=sql(f"select * from gf_recurring where id={vr}"); st_=[]
for r_,x_ in(('fixa.alternar',{}),('fixa.salvar',{'version':'1','description':'x','amount':'1','day':'1','where':'c'+vb,'category':cv('Salário'),'from_date':str(HOJE)})): envia(ana,r_,{'id':vr,**x_},vw); st_.append(ana.st)
ana.get(f'index.php?r=fixas&e={vw}&editar={vr}'); ok('depósito do vale não muda por Contas fixas',st_+[ana.st]==[404]*3 and sql(f"select * from gf_recurring where id={vr}")==rv0,st_)
for r_ in('conta.salvar','carteira.salvar'): envia(ana,r_,{'id':va,'version':'1','name':'Furo','kind':'corrente','opening':'9','opening_date':'2025-01-01'},vw); ok('vale não é alterado por '+r_,ana.st==404 and sql(f"select concat(name,kind) from gf_accounts where id={va}")=='Vale Anavale')
VS(id=vb,version='1',from_date=str(HOJE)); ok('conta comum não vira vale',ana.st==404 and sql(f"select kind from gf_accounts where id={vb}")=='corrente')
# mudança de valor e dia
VV=lambda **f:VS(**{'id':va,'version':ver(va),'from_date':str(HOJE),**f}); an_=[x_ for x_ in vd() if x_.endswith(':1')]
VV(amount='700',day='15'); r_=vd(); ok('valor novo vale só para os próximos depósitos',r_[:len(an_)]==an_ and len(r_)>len(an_) and all(x_[8:16]=='15:70000' for x_ in r_[len(an_):]),r_)
VV(amount='800',day='15',from_date=addm(MES,3)+'-01'); fig(ana,addm(MES,4),vw); ok('mudança marcada para daqui a 3 meses não altera os anteriores',[x_ for x_ in vd() if x_>=addm(MES,1)]==[f'{addm(MES,k_)}-15:{c_}:0' for k_,c_ in((1,70000),(2,70000),(3,80000),(4,80000))],vd())
v0=ver(va); VS(id=va,version=int(v0)-1,from_date=str(HOJE),amount='1'); ok('duas pessoas editando o vale: a segunda é avisada','Outra pessoa alterou' in ana.t and sql(f'select amount_cents from gf_recurring where id={vr}')=='80000'); VV(amount='800',day='15',opening_date=str(HOJE)); ok('início do vale não passa dos lançamentos','Já há lançamentos antes desta data' in ana.t)
dp=sql(f"select id from gf_entries where recurring_id={vr} and recurring_month='{m2}-01'"); envia(ana,'lancamento.salvar',{'id':dp,'version':2,'description':'Depósito do vale','amount':'550','date':dia(m2,31),'where':'c'+va,'category':cat('Vale-alimentação',vw),'paid':''},vw); ana.get(KP); ok('depósito desmarcado à mão não volta a contar sozinho',sql(f'select concat(amount_cents,paid) from gf_entries where id={dp}')=='550000',(ana.st,vd()))
sql(f"update gf_entries set paid=0,version=1 where id={dp}"); cs=[]
for i in range(8): z=C();z.ck=dict(ana.ck);cs.append(z)
with ThreadPoolExecutor(8) as p: st=list(p.map(lambda z:z.req('GET',KP).st,cs))
ok('8 acessos simultâneos recebem o depósito uma vez',set(st)=={200} and sql(f'select concat(paid,version) from gf_entries where id={dp}')=='12' and sql(f"select count(*)=count(distinct recurring_month) from gf_entries where recurring_id={vr}")=='1',st)
# acesso, idiomas e backup
xav.csrf('index.php?r=seguranca'); xav.post('vale.salvar',{'e':vw,'name':'F','amount':'1','day':'1','opening':'0','opening_date':MES+'-01'},follow=False); ok('estranho não cria vale',xav.st==404); lia.csrf('index.php?r=seguranca'); lia.post('vale.salvar',{'e':1,'name':'F','amount':'1','day':'1','opening':'0','opening_date':MES+'-01'},follow=False); ok('leitor não cria vale',lia.st==403)
ana.csrf('index.php?r=seguranca'); ana.post('vale.salvar',{'e':1,'id':va,'version':'1','name':'F','amount':'1','day':'1','opening':'0','opening_date':MES+'-01','from_date':str(HOJE)},follow=False); ok('vale de outro espaço não é alterado',ana.st==404)
LI(ana,idioma='en',moeda='BRL',visto='1'); ok('vale em inglês','Meal allowance' in ana.get(KP).t and 'Next deposit' in ana.t and 'Meal allowance' in ana.get(f'index.php?r=categorias&e={vw}').t); LI(ana,idioma='es',moeda='BRL',visto='1'); ok('vale em espanhol','Próximo depósito' in ana.get(KP).t and 'Vale de alimentación' in ana.t); LI(ana,idioma='pt',moeda='BRL')
VR=lambda w_:sql(f"select name,kind,opening_cents from gf_accounts where workspace_id={w_} order by name;select type,amount_cents,day,generated_until,active from gf_recurring where workspace_id={w_};select date,description,amount_cents,paid from gf_entries where workspace_id={w_} and deleted_at is null order by date,description,amount_cents"); b_=VR(vw)
st,h,BV=raw(ana,'backup.baixar',{'e':vw,'current':PW[A],'_csrf':ana.csrf(f'index.php?r=backup&e={vw}')}); m=rest(ana,BV); ok('backup com vale volta igual',m and VR(m.group(1))==b_,c1(ana.t)[:300]); vz=m.group(1); ana.get(f'index.php?r=cartoes&e={vz}'); ok('vale restaurado continua depositando','Vale Ana' in ana.t and VR(vz)==b_); unlock()
# arquivar
ct2=lambda i_:sql(f"select concat(a.archived,char(58),r.active) from gf_accounts a join gf_recurring r on r.account_id=a.id where a.id={i_}")
AV=lambda:envia(ana,'cadastro.arquivar',{'what':'conta','id':va,'version':ver(va),'toggle':'1'},vw,KP); AV(); ok('vale com saldo não arquiva','O saldo deste vale' in ana.t and '<h1>Cartões' in ana.t and VR(vw)==b_,c1(ana.t)[:300])
sql(f"delete from gf_entries where description='Compra futura' and workspace_id={vw}"); sd=vs_(); anota(ana,'despesa','Acerto',f'{sd//100},{sd%100:02d}',str(HOJE),'c'+va,cv('Diversos'),vw); AV(); ok('vale zerado arquiva e para de depositar',ct2(va)=='1:0',c1(ana.t)[:300]); fig(ana,addm(MES,3),vw); ok('arquivado não cria depósito futuro',not any(x_.endswith(':0') for x_ in vd()),vd()); n0=len(vd())
AV(); ana.get(KP); ok('reativar volta a depositar sem repetir mês',ct2(va)=='0:1' and any(x_.startswith(addm(MES,1)+'-15:80000:0') for x_ in vd()) and sql(f"select count(*)=count(distinct recurring_month) from gf_entries where recurring_id={vr}")=='1',(ct2(va),vd()))
# ---------- veículos
unlock(); LI(ana,idioma='pt',moeda='BRL'); ana.post('espaco.criar',{'name':'Garagem','kind':'casa'},'index.php'); gw=sql("select max(id) from gf_workspaces"); VP=f'index.php?r=veiculos&e={gw}'
envia(ana,'conta.salvar',{'name':'Banco G','kind':'corrente','opening':'10.000','opening_date':'2025-01-01'},gw); envia(ana,'conta.salvar',{'name':'Velha','kind':'corrente','opening':'0','opening_date':'2025-01-01'},gw); envia(ana,'cartao.salvar',{'name':'Card G','closing_day':'10','due_day':'17','limit':''},gw)
gb=sql(f"select id from gf_accounts where workspace_id={gw} and name='Banco G'"); gk=sql(f"select id from gf_cards where workspace_id={gw}"); gc=sql(f"select id from gf_categories where workspace_id={gw} and name='Veículo'")
LI(ana,idioma='en',moeda='USD',visto='1'); envia(ana,'conta.salvar',{'name':'Dollar G','kind':'corrente','opening':'10','opening_date':'2025-01-01'},gw); LI(ana,idioma='pt',moeda='BRL'); gd=sql(f"select id from gf_accounts where workspace_id={gw} and currency='USD'")
ana.get(VP); ok('página de veículos vazia convida a cadastrar','Cadastrar veículo' in ana.t)
CV=lambda cl=ana,ws=None,**f:envia(cl,'veiculo.salvar',{'name':'Gol <b>1</b>','maker':'VW','model':'Gol','plate':'abc1d23','tank':'50','odometer':'20.000',**f},ws or gw,f'index.php?r=veiculo&e={ws or gw}')
for nome,x_ in(('sem nome',{'name':''}),('sem tanque',{'tank':''}),('com tanque de 5000 litros',{'tank':'5000'}),('com odômetro quebrado',{'odometer':'1,5'})): CV(**x_); ok('recusa veículo '+nome,ana.st==422 and sql('select count(*) from gf_vehicles')=='0',ana.st)
CV(); gv=sql('select max(id) from gf_vehicles'); ok('cadastra veículo com odômetro; o sistema tem os 19 tipos de serviço',sql(f"select concat_ws(':',plate,tank_ml,currency) from gf_vehicles where id={gv}")=='ABC1D23:50000:BRL' and '20.000 km' in ana.t and '&lt;b&gt;1' in ana.t and '<b>1</b>' not in ana.t and sql('select count(*),count(std) from gf_vehicle_services')=='19\t19',c1(ana.t)[:300])
CV(name='Moto',tank='12',odometer=''); gm=sql('select max(id) from gf_vehicles'); ok('segundo veículo',gm!=gv); sql(f'delete from gf_vehicle_logs where vehicle_id={gv}')
LF=lambda i=0,q='':f'index.php?r=veiculo.registro&e={gw}'+(f'&id={i}' if i else f'&v={gv}')+q
def reg(cl=ana,i=0,**f): cl.post('veiculo.registrar',{'e':gw,'v':gv,'id':i,'version':sql(f'select version from gf_vehicle_logs where id={i}') if i else 0,'where':'c'+gb,'paid':'1',**f},LF(i)); return cl
ab=lambda d_,km_,*c_,cl=ana,i=0,**f:reg(cl,i,kind='abastecimento',date=d_,odometer=km_,**{k_+str(n_+1):v_ for n_,t_ in enumerate(c_) for k_,v_ in zip(('fuel','liters','value'),t_)},**f)
ma=lambda d_,i=0,**f:reg(ana,i,kind='manutencao',date=d_,**f)
ul=lambda:sql('select max(id) from gf_vehicle_logs'); ge=lambda l_:sql(f"select concat_ws(':',amount_cents,coalesce(account_id,'-'),coalesce(card_id,'-'),coalesce(date_format(invoice_month,'%Y-%m'),'-'),coalesce(part,'-'),paid) from gf_entries where vehicle_log_id={l_} and deleted_at is null order by part").split('\n')
G,ET='gasolina','etanol'; ch='full'
ab('2025-02-01','10000',(G,'40','240,00'),full=1); l1_=ul(); ok('abastecimento vira uma despesa na conta',ge(l1_)==[f'24000:{gb}:-:-:-:1'] and 'Abastecimento salvo' in ana.t and 'sem média ainda' in ana.t,(ge(l1_),c1(ana.t)[:300]))
ab('2025-02-10','10.400',(G,'40,000','240'),full=1); ok('média entre dois tanques cheios','10,0 km/l' in re.search(r'Média geral</dt><dd>([^<]+)',ana.t).group(1),c1(ana.t)[:400]); ok('tanque com resto desconhecido não conta para a média do combustível','Média por combustível' not in ana.t)
ab('2025-02-20','10500',(G,'10','60')); ab('2025-03-01','10850',(G,'35','210'),full=1); ab('2025-03-10','11130',(ET,'40','160'),full=1); ab('2025-03-20','11600',(G,'20','120'),(ET,'10','40'),full=1,missed=1); lm=ul(); ab('2025-04-01','11900',(G,'15','90'),(ET,'15','60'),full=1); ln=ul()
av=re.findall(r'(\d+,\d) km/l',ana.t.split('Registro</th>')[1]); ok('parciais somam no trecho e o esquecido descarta só o dele',av==['10,0','7,0','10,0','10,0'],av); ok('média geral pondera os trechos','9,2 km/l' in re.search(r'Média geral</dt><dd>([^<]+)',ana.t).group(1))
t_=c1(ana.t.split('Média por combustível')[1].split('</table>')[0]); ok('média de cada combustível segue o que estava no tanque, e não o que entrou no fim','Gasolina 8,6 km/l 730 85,00 l' in t_ and 'Etanol' not in t_,t_)
ok('dois combustíveis na mesma abastecida: um lançamento com a soma',sql(f'select group_concat(fuel,volume_ml order by fuel) from gf_vehicle_fuels where log_id={ln}')=='gasolina15000,etanol15000' and ge(ln)==[f'15000:{gb}:-:-:-:1'],ge(ln)); f_=fig(ana,'2025-03',gw); ok('mês conta o gasto uma vez',f_[2]==21000+16000+16000,f_)
nl=lambda:sql('select count(*) from gf_vehicle_logs')+sql(f'select count(*) from gf_entries where workspace_id={gw}'); n0=nl()
for nome,args,x_ in(('odômetro menor que o anterior',('2025-04-10','11800',(G,'10','60')),{}),('odômetro maior que o seguinte',('2025-02-05','10401',(G,'10','60')),{}),('data futura',(str(HOJE+DT.timedelta(1)),'12000',(G,'10','60')),{}),('mais litros que o tanque',('2025-04-10','12000',(G,'61','60')),{}),('combustível repetido',('2025-04-10','12000',(G,'5','30'),(G,'5','30')),{}),('combustível inventado',('2025-04-10','12000',('agua','5','30')),{}),('segundo combustível sem litros',('2025-04-10','12000',(G,'5','30'),(ET,'','30')),{}),('valor zero',('2025-04-10','12000',(G,'5','0')),{}),('sem conta',('2025-04-10','12000',(G,'5','30')),{'where':''}),('conta em dólar',('2025-04-10','12000',(G,'5','30')),{'where':'c'+gd}),('conta de outro espaço',('2025-04-10','12000',(G,'5','30')),{'where':'c'+a1}),('vale-alimentação',('2025-04-10','12000',(G,'5','30')),{'where':'c'+va})): ab(*args,**x_); ok('recusa abastecimento: '+nome,ana.st==422 and nl()==n0,(ana.st,c1(ana.t)[:200]))
ok('formulário volta com o que foi digitado','value="2025-04-10"' in ana.t and 'value="12000"' in ana.t)
# dois de três: litros, preço por litro e total
cx=lambda n_,c_,i=0,**f:reg(ana,i,**{'kind':'abastecimento','date':'2025-04-10','odometer':'12000','outside':1,'version':sql(f'select version from gf_vehicle_logs where id={i}') if i else 0},**{f'fuel{n_}':c_[0],f'liters{n_}':c_[1],f'unit{n_}':c_[2],f'value{n_}':c_[3]},**f); fz=lambda:sql(f"select group_concat(fuel,':',volume_ml,':',amount_cents order by fuel) from gf_vehicle_fuels where log_id={ul()}")
apaga=lambda:envia(ana,'veiculo.excluir-registro',{'id':ul(),'version':sql(f'select version from gf_vehicle_logs where id={ul()}')},gw)
for nome,c_,q_ in(('litros e preço dão o total',(G,'40','5,799',''),'gasolina:40000:23196'),('preço e total dão os litros',(G,'','5,799','100'),'gasolina:17244:10000'),('litros e total bastam',(G,'17,244','','100,00'),'gasolina:17244:10000'),('os três, com o arredondamento da bomba',(G,'17,244','5,799','100,00'),'gasolina:17244:10000')): cx(1,c_); ok(nome,fz()==q_,(fz(),q_,ana.st)); apaga()
cx(1,(G,'','6','60'),fuel2=ET,unit2='4,000',value2='20',fuel3='diesel',liters3='2',unit3='5.5'); ok('a conta vale para os três combustíveis',fz()=='gasolina:10000:6000,etanol:5000:2000,diesel:2000:1100',fz())
ana.get(LF(ul())); ok('editar mostra o preço por litro de cada um',all(f'name="unit{n_}" type="text" value="{p_}"' in ana.t for n_,p_ in((1,'6,000'),(2,'4,000'),(3,'5,500'))),re.findall(r'name="unit\d"[^>]*value="[^"]*"',ana.t)); apaga(); pc=lambda q='',i=0:json.loads(html.unescape((re.search(r'data-precos="([^"]*)"',ana.get(LF(i,q)).t) or [0,'{}'])[1]))
cx(1,(G,'10','6,199','')); ok('novo abastecimento traz o último preço de cada combustível do espaço',pc().get(G)=='6,199' and pc(f'&v={gm}').get(G)=='6,199' and 'O preço vem do último' in ana.t,pc()); apaga(); ok('registro excluído não dá o preço',pc().get(G)=='6,000',pc()); ok('manutenção não traz preço',pc('&tipo=manutencao')=={})
n0=nl()
for nome,c_ in(('só com os litros',(G,'10','','')),('só com o preço',(G,'','5','')),('com preço zero',(G,'10','0','')),('com preço de quatro casas',(G,'10','5,7999','')),('com os três sem combinar',(G,'10','5','60')),('com litros calculados acima do tanque',(G,'','1','400'))): cx(1,c_); ok('recusa abastecimento '+nome,ana.st==422 and nl()==n0,(ana.st,c1(ana.t)[:200]))
# manutenção
sv=lambda n_:sql(f"select id from gf_vehicle_services where name='{n_}'"); so,sf=sv('Troca de Óleo'),sv('Filtro de Óleo')
ma('2025-04-05',odometer='12.000',**{'service'+so:1,'service'+sf:1,'price'+so:'200','price'+sf:'50,50','other1':'Palheta <i>','other_price1':'30','where':'k'+gk,'parts':3,'place':'Oficina Z'}); l2_=ul(); ok('manutenção com vários serviços, um digitado e 3 parcelas no cartão',ge(l2_)==[f'9350:-:{gk}:2025-04:1:1',f'9350:-:{gk}:2025-05:2:1',f'9350:-:{gk}:2025-06:3:1'] and sv('Palheta <i>')=='' and 'Palheta &lt;i&gt;' in ana.t and 'Troca de Óleo' in ana.t,(ge(l2_),c1(ana.t)[:300]))
n0=nl()
for nome,x_ in(('sem serviço',{'total':'10'}),('sem valor',{'service'+so:1}),('soma maior que o total',{'service'+so:1,'price'+so:'20','total':'10'}),('serviço inventado',{'service999999':1,'total':'10'}),('serviço repetido',{'service'+so:1,'other1':'troca de oleo','total':'10'}),('valor sem nome',{'service'+so:1,'other_price1':'5','total':'10'})): ma('2025-04-06',**x_); ok('recusa manutenção '+nome,ana.st==422 and nl()==n0,ana.st)
ma('2025-04-06',**{'service'+so:1,'total':'0'}); ok('manutenção sem custo não cria lançamento',ge(ul())==[''] and 'Manutenção salva' in ana.t); ma('2025-04-07',**{'service'+so:1,'total':'80','outside':1}); lo_=ul(); ok('gasto fora das contas fica só no veículo',ge(lo_)==[''] and 'fora das contas' in ana.t)
# edição e exclusão mantêm os dois lados iguais
ma('2025-04-05',i=l2_,odometer='12000',**{'service'+so:1,'total':'100','where':'k'+gk,'parts':2}); ok('editar refaz as parcelas',[x_.split(':')[0] for x_ in ge(l2_)]==['5000','5000'] and sql(f'select count(*) from gf_vehicle_items where log_id={l2_}')=='1',ge(l2_)); ma('2025-04-05',i=l2_,**{'service'+so:1,'total':'100'}); ok('editar troca o cartão pela conta',ge(l2_)==[f'10000:{gb}:-:-:-:1'],ge(l2_))
e1_=sql(f'select id from gf_entries where vehicle_log_id={l1_}'); ana.get(f'index.php?r=lancamento&e={gw}&id={e1_}'); ok('lançamento do veículo abre o registro dele','Editar registro' in ana.t and 'value="10.000"' in ana.t); b_=ge(l1_)
for r_,x_ in(('lancamento.salvar',{'version':1,'description':'x','amount':'1','date':'2025-02-01','where':'c'+gb,'category':gc}),('lancamento.excluir',{'version':1})): envia(ana,r_,{'id':e1_,**x_},gw); ok('lançamento do veículo não muda por '+r_,ge(l1_)==b_ and 'é de um veículo' in ana.t,(ge(l1_),ana.st))
ab('2025-02-01','10000',(G,'40','250'),i=l1_,full=1,version=1); ok('editar abastecimento atualiza a despesa',ge(l1_)==[f'25000:{gb}:-:-:-:1']); ab('2025-02-01','10000',(G,'40','1'),i=l1_,full=1,version=1); ok('duas pessoas no mesmo registro: a segunda é avisada','Outra pessoa alterou' in ana.t and ge(l1_)==[f'25000:{gb}:-:-:-:1'])
ab('2025-02-01','10000',(G,'40','250'),i=l1_,full=1,paid=''); vl=sql(f'select version from gf_vehicle_logs where id={l1_}'); envia(ana,'lancamento.pagar',{'id':e1_,'version':sql(f'select version from gf_entries where id={e1_}')},gw); ok('marcar pago no mês vale e avisa quem estava editando',ge(l1_)[0].endswith(':1') and int(sql(f'select version from gf_vehicle_logs where id={l1_}'))==int(vl)+1)
envia(ana,'veiculo.excluir-registro',{'id':ln,'version':1},gw); ok('excluir tira o registro e a despesa',ge(ln)==[''] and 'Excluiu sem querer' in ana.t and sql(f'select deleted_at is not null from gf_vehicle_logs where id={ln}')=='1'); eid=sql(f'select id from gf_entries where vehicle_log_id={ln}'); envia(ana,'lancamento.restaurar',{'id':eid},gw); ok('a despesa não volta sem o registro',ge(ln)==['']); envia(ana,'veiculo.restaurar-registro',{'id':ln},gw); ok('desfazer devolve os dois',ge(ln)==[f'15000:{gb}:-:-:-:1'] and 'Registro restaurado' in ana.t)
# ao mesmo tempo: o odômetro continua em ordem
def junto(i): z=C();z.ck=dict(ana.ck);return z.req('POST','index.php?r=veiculo.registrar',{'e':gw,'v':gv,'id':0,'version':0,'kind':'odometro','date':f'2025-05-0{i+1}','odometer':str(13000-i*100),'_csrf':tk_}).st
tk_=ana.csrf(LF(0,'&tipo=odometro')); n0=int(sql(f"select count(*) from gf_vehicle_logs where vehicle_id={gv} and kind='odometro'"))
with ThreadPoolExecutor(6) as p: st=list(p.map(junto,range(6)))
ok('registros simultâneos fora de ordem: só um entra',sorted(st)==[303]+[422]*5 and int(sql(f"select count(*) from gf_vehicle_logs where vehicle_id={gv} and kind='odometro'"))==n0+1,st)
# outras despesas, categoria automática, custo por km e comparação
ds=lambda **f:reg(ana,kind='despesa',**{'date':'2025-04-08',**f}); n0=nl()
for nome,x_ in(('sem tipo',{'total':'10'}),('outra sem nome',{'expense':'outra','total':'10'}),('sem valor',{'expense':'IPVA'}),('valor zero',{'expense':'IPVA','total':'0'})): ds(**x_); ok('recusa despesa '+nome,ana.st==422 and nl()==n0,ana.st)
ds(expense='IPVA',total='900',where='k'+gk,parts=3); li=ul(); ok('IPVA em 3 parcelas, sem odômetro',len(ge(li))==3 and 'Despesa salva' in ana.t and 'IPVA' in ana.t); ds(expense='outra',expense_name='Lavagem',total='40'); ok('despesa com nome digitado',sql(f'select name,std from gf_vehicle_items where log_id={ul()}')=='Lavagem\tNULL')
ana.get(LF(li)); ok('formulário da despesa volta preenchido','value="IPVA" selected' in ana.t and 'value="900,00"' in ana.t,c1(ana.t)[:300]); ok('nas contas tudo aparece como Veículos',sql(f'select count(distinct description),max(description),min(category_id),max(category_id) from gf_entries where vehicle_log_id is not null and workspace_id={gw}')==f'1\tVeículos\t{gc}\t{gc}')
ana.get(VP+'&v='+gv+'&ano=2025'); t_=c1(ana.t); ok('ano soma as outras despesas e mostra o custo por km','Outras despesas R$ 940,00' in t_ and re.search(r'Custo por km R\$ \d,\d\d',t_),t_[:1500]); ok('sem média do etanol, a comparação explica o que falta','A comparação aparece quando' in t_)
sql(f"update gf_categories set archived=1 where id={gc}"); ds(expense='Multa',total='130'); ok('categoria arquivada continua servindo',ge(ul())==[f'13000:{gb}:-:-:-:1']); sql(f"update gf_categories set archived=0,name='Carros',std=null where id={gc}"); ds(expense='Pedágio',total='12'); ok('sem a categoria Veículo, ela é criada',sql(f"select concat(name,std) from gf_categories c join gf_entries e on e.category_id=c.id where e.vehicle_log_id={ul()}")=='VeículoVeículo',c1(ana.t)[:300])
CV(name='Flex',odometer=''); gx=sql('select max(id) from gf_vehicles')
for d_,k_,c_,l_,p_ in(('2025-01-01','100',G,'50','300'),('2025-01-02','600',ET,'50','190'),('2025-01-03','950',ET,'50','190'),('2025-01-04','1300',ET,'50','190'),('2025-01-05','1650',ET,'50','190'),('2025-01-06','2000',ET,'50','190')): ab(d_,k_,(c_,l_,p_),full=1,v=gx)
t_=c1(ana.t); ok('etanol e gasolina comparados pela média real','etanol rende 70% do que rende' in t_ and 'compensa o etanol' in t_ and 'etanol R$ 3,800' in t_,t_[:900]); ab('2025-01-07','2350',(ET,'50','225'),full=1,v=gx); ok('etanol caro: compensa a gasolina','compensa a gasolina' in c1(ana.t)); envia(ana,'cadastro.arquivar',{'what':'veiculo','id':gx,'version':1,'toggle':1},gw)
# lembretes
dia=lambda n_:str(HOJE+DT.timedelta(n_)); rf=lambda q=f'&v={gv}':f'index.php?r=veiculo.lembrete&e={gw}'+q
def lem(i=0,**f): ana.post('veiculo.lembrete-salvar',{'e':gw,'v':gv,'id':i,'version':sql(f'select version from gf_vehicle_reminders where id={i}') if i else 0,'what':'Filtro de Óleo','mail':1,**f},rf(f'&id={i}' if i else f'&v={gv}'))
nr=lambda:sql('select count(*) from gf_vehicle_reminders'); lr=lambda i_:sql(f"select concat_ws(':',coalesce(due_date,'-'),coalesce(due_km,'-'),done,mailed) from gf_vehicle_reminders where id={i_}")
for nome,x_ in(('sem data nem km',{}),('sem serviço',{'what':'','due_date':dia(1)}),('outro sem nome',{'what':'outro','due_date':dia(1)}),('repetição zero',{'every_months':'0'}),('repetição de 300 meses',{'every_months':'300'}),('data inventada',{'due_date':'2025-02-31'})): lem(**x_); ok('recusa lembrete '+nome,ana.st==422 and nr()=='0',ana.st)
lem(due_date=dia(16),due_km='13.501'); rid=sql('select max(id) from gf_vehicle_reminders'); NT='Manutenção chegando'; ok('longe da data e do km não avisa',lr(rid)==f'{dia(16)}:13501:0:0' and NT not in ana.t and 'Filtro de Óleo' in ana.t,(lr(rid),c1(ana.t)[:400]))
lem(i=rid,due_date=dia(15)); ok('avisa 15 dias antes',NT in ana.t); lem(i=rid,due_km='13.500'); km_=sql(f'select max(odometer) from gf_vehicle_logs where vehicle_id={gv} and deleted_at is null'); lem(i=rid,due_km=str(int(km_)+500)); ok('avisa 500 km antes',NT in ana.t and 'faltam 500 km' in ana.t,(km_,c1(ana.t)[:400])); lem(i=rid,due_km=str(int(km_)+501)); ok('com 501 km ainda não',NT not in ana.t); lem(i=rid,due_date=dia(0)); ok('no dia ainda não é atraso',NT in ana.t and 'Manutenção atrasada' not in ana.t)
lem(i=rid,due_date=dia(-1),every_months=6); hr=f'index.php?r=veiculo.registro&amp;e={gw}&amp;v={gv}&amp;tipo=manutencao&amp;lembrete={rid}'
ok('atrasada aparece ao entrar, no mês e em veículos, com o link do cadastro',all('Manutenção atrasada' in ana.get(u_).t and hr in ana.t for u_ in('index.php?r=inicio',f'index.php?r=mes&e={gw}',VP)),c1(ana.t)[:400]); ok('outro espaço não mostra o lembrete','Manutenção atrasada' not in ana.get('index.php?r=mes&e=1').t); ok('estranho não vê o lembrete','Manutenção atrasada' not in xav.get('index.php?r=inicio').t)
ana.get(html.unescape(hr)); ok('link abre a manutenção do veículo com o serviço marcado',re.search(rf'name="service{sf}" value="1" checked',ana.t) and f'name="v" value="{gv}"' in ana.t and f'name="reminder" value="{rid}"' in ana.t)
import email,email.policy
CV_=CR
def avisos(): C().req('GET',CV_); time.sleep(.6); return {(m_['to'].addresses[0].addr_spec,m_['subject'],m_.get_content()) for m_ in (email.message_from_bytes(m_.encode(),policy=email.policy.default) for m_ in MAIL) if re.search('veículo|vehicle',m_['subject'],re.I)}
avisos(); sql(f"insert into gf_members values({gw},{uid[E]},'editor',utc_timestamp()),({gw},{uid[L]},'leitor',utc_timestamp()); update gf_users set lang='en' where id={uid[E]}"); MAIL.clear(); ok('e-mail não se repete',avisos()==set() and lr(rid).endswith(':0:2'),lr(rid))
sql(f"update gf_vehicle_reminders set due_date='{dia(3)}',mailed=0 where id={rid}"); a_=avisos(); ok('e-mail avisa quem pode lançar, no idioma de cada um',{(x_[0],x_[1]) for x_ in a_}=={(A,'Manutenção de veículo chegando'),(E,'Vehicle maintenance coming up')} and all('lembrete='+rid in x_[2] and 'https://exemplo.test/' in x_[2] for x_ in a_) and any('Oil filter' in x_[2] for x_ in a_),a_)
MAIL.clear(); sql(f"update gf_vehicle_reminders set due_date='{dia(-1)}' where id={rid}"); a_=avisos(); ok('outro e-mail quando atrasa',{x_[1] for x_ in a_}=={'Manutenção de veículo atrasada','Vehicle maintenance overdue'} and any('ATRASADA' in x_[2] for x_ in a_),a_); MAIL.clear(); sql(f"update gf_vehicle_reminders set mailed=0 where id={rid}"); RECUSA.append(1); avisos(); RECUSA.clear(); recusas=sh(PHP,'sh','-c',f'cat {ROOT}app/storage/logs/*.php').stdout.count('data not accepted'); ok('envio que falha espera uma hora e tenta de novo',lr(rid).endswith(':0:0') and avisos()==set()); sql(f"update gf_vehicle_reminders set mail_failed_at=mail_failed_at-interval 61 minute where id={rid}"); ok('na nova tentativa o e-mail sai',len(avisos())==2 and lr(rid).endswith(':0:2'),lr(rid)); MAIL.clear(); sql(f"update gf_vehicle_reminders set mail=0,mailed=0 where id={rid}"); ok('aviso desmarcado não manda e-mail',avisos()==set()); go=sql(f'select org_id from gf_workspaces where id={gw}'); sql(f"update gf_vehicle_reminders set mail=1 where id={rid}; update gf_orgs set suspended_at=utc_timestamp() where id={go}"); ok('organização suspensa não manda e-mail',avisos()==set()); sql(f"update gf_orgs set suspended_at=null where id={go}; update gf_vehicle_reminders set mailed=2 where id={rid}")
lia.get(f'index.php?r=mes&e={gw}'); ok('leitor vê o aviso sem o link de cadastro','Manutenção atrasada' in lia.t and 'lembrete='+rid not in lia.t); sql(f"delete from gf_members where workspace_id={gw} and user_id in ({uid[E]},{uid[L]}); update gf_users set lang='pt' where id={uid[E]}")
ma('2025-04-04',**{'service'+sf:1,'total':'5'}); ok('manutenção antiga não mexe no lembrete',lr(rid)==f'{dia(-1)}:-:0:2',lr(rid)); ma(dia(0),reminder=rid,**{'service'+sf:1,'total':'5'}); lr_=ul(); mes6=sql(f"select date_add('{dia(0)}',interval 6 month)"); ok('registrar a manutenção agenda a próxima',lr(rid)==f'{mes6}:-:0:0' and 'Manutenção atrasada' not in ana.t,(lr(rid),mes6)); envia(ana,'veiculo.excluir-registro',{'id':lr_,'version':1},gw); ok('excluir o registro devolve o lembrete atrasado',lr(rid).startswith(f'{dia(-1)}:-:0:'),lr(rid)); envia(ana,'veiculo.restaurar-registro',{'id':lr_},gw); ok('restaurar o registro agenda de novo',lr(rid)==f'{mes6}:-:0:0',lr(rid))
lem(what='outro',what_name='Vistoria',due_date=dia(5),mail=''); r2=sql('select max(id) from gf_vehicle_reminders'); ma(dia(0),other1='vistoria',total='10'); ok('lembrete de uma vez termina com o serviço de mesmo nome',lr(r2)==f'{dia(5)}:-:1:0',lr(r2)); lem(what='IPVA',due_date=dia(2)); r3=sql('select max(id) from gf_vehicle_reminders'); ok('lembrete de IPVA leva a outra despesa',f'tipo=despesa&amp;lembrete={r3}' in ana.t and 'value="IPVA" selected' in ana.get(LF(0,f'&tipo=despesa&lembrete={r3}')).t); ana.get(rf(f'&id={r3}')); b_='value="IPVA" selected' in ana.t; envia(ana,'veiculo.lembrete-excluir',{'id':r3},gw,rf(f'&id={r3}')); ok('editar e excluir lembrete',b_ and nr()=='2' and 'Lembrete excluído' in ana.t)
lem(what='Pneus',every_km='10.000'); r4=sql('select max(id) from gf_vehicle_reminders'); km_=int(sql(f'select max(odometer) from gf_vehicle_logs where vehicle_id={gv} and deleted_at is null')); ok('só a repetição em km conta do odômetro atual',lr(r4)==f'-:{km_+10000}:0:0',lr(r4))
# gráficos e PDF
ana.get(VP+'&v='+gv+'&ano=2025&periodo=tudo'); t_=c1(ana.t); ok('gráficos de gasto, despesas, consumo e preço',ana.t.count('<svg class="chart"')>=5 and all(x_ in t_ for x_ in('Gasto com combustível (R$)','Todas as despesas (R$)','Consumo (km/l)','Preço por litro, gasolina (R$)')),t_[:600])
gm3=int(sql(f"select sum(amount_cents) from gf_vehicle_logs where vehicle_id={gv} and kind='abastecimento' and deleted_at is null and date like '2025-03%'")); ok('gráfico soma o mês certo',f'março de 2025: R$ {gm3//100},{gm3%100:02d}' in html.unescape(ana.t),gm3); ok('período de 12 meses começa há 11 meses',addm(str(HOJE)[:7],-12) not in ana.get(VP+'&v='+gv).t.split('id="gastos"')[0] and 'fevereiro de 2025: ' not in ana.t)
def ptx(b_): return ' '.join(re.sub(rb'\\([()\\])',rb'\1',x_).decode('cp1252') for s_ in re.findall(rb'/FlateDecode[^>]*>>\s*stream\n(.*?)\nendstream',b_,re.S) for x_ in re.findall(rb'\(((?:[^()\\]|\\.)*)\) Tj',zlib.decompress(s_)))
def pdf(cl,q_): st,h,b_=raw(cl,q_+'&formato=pdf'); return st,(ptx(b_) if b_[:5]==b'%PDF-' else ''),b_
st,p_,b_=pdf(ana,f'veiculos&e={gw}&v={gv}&ano=todos'); ok('PDF do veículo com médias, gráficos, lembretes e registros',st==200 and all(x_ in p_ for x_ in('Relatório do veículo Gol <b>1</b>','Média por combustível','Ao longo do tempo','Gastos de todos os anos','Filtro de Óleo','IPVA','Palheta' if 'Palheta' in ana.t else 'Lavagem')),p_[:500])
anota(ana,'despesa','Pão com um nome bem comprido para não caber em uma linha só','12,34','2025-03-07','c'+gb,sql(f"select id from gf_categories where workspace_id={gw} and std='Alimentação'"),gw); sql(f"insert into gf_loans(workspace_id,direction,name,note,currency,updated_at) values({gw},'fornecido','Primo','','BRL',now()); insert into gf_investments(workspace_id,name,kind,owner,currency,updated_at) values({gw},'Tesouro','renda_fixa','','BRL',now())")
ln_,iv_=sql(f'select id from gf_loans where workspace_id={gw}'),sql(f'select id from gf_investments where workspace_id={gw}'); go=sql(f'select org_id from gf_workspaces where id={gw}')
sql(f"insert into gf_accounts(workspace_id,name,kind,opening_cents,opening_date,currency,updated_at) values({gw},'Fria','cripto',50000000,'2025-01-01','BTC',now())")
PD=((f'mes&e={gw}&mes=2025-03','Março de 2025','não caber'),(f'fatura&e={gw}&cartao={gk}&mes=2025-05','Fatura Card G','Falta pagar'),(f'emprestimos&e={gw}','A receber','Primo'),(f'emprestimo&e={gw}&id={ln_}','Primo','Movimentos'),(f'investimentos&e={gw}','Tesouro','a informar'),(f'investimento&e={gw}&id={iv_}','Tesouro','Movimentos'),(f'cripto&e={gw}&moeda=BTC','Custo de','Fria'),(f'vendas&e={gw}','Vendas de criptomoedas','Nenhuma venda'),(f'espaco.registro&id={gw}','Registro de alterações','Criou lembrete'),(f'organizacao.auditoria&o={go}','Corrente verificada','Endereço IP'),(f'veiculos&e={gw}&v={gv}','Relatório do veículo','Custo por km'))
for q_,x_,y_ in PD:
    st,p_,b_=pdf(ana,q_); pg=len(re.findall(rb'/Type /Page\b',b_)); ok('PDF: '+q_.split('&')[0],st==200 and x_ in p_ and y_ in p_ and p_.count('Desenvolvido por Lucas José Bernardi')==pg>0,(st,pg,p_[:300])); ok('estranho não baixa o PDF: '+q_.split('&')[0],pdf(xav,q_)[:2]==(404,''))
ok('filtro da tela vale no PDF','Veículos' not in pdf(ana,f"mes&e={gw}&mes=2025-03&categoria="+sql(f"select id from gf_categories where workspace_id={gw} and std='Alimentação'"))[1]); ana.get(f'index.php?r=mes&e={gw}&mes=2025-03'); ok('página do mês tem o botão do PDF com o mês','formato=pdf&amp;r=mes&amp;e='+gw+'&amp;mes=2025-03' in ana.t); LI(ana,idioma='en',moeda='BRL',visto='1'); ok('PDF em inglês','Vehicle report' in pdf(ana,f'veiculos&e={gw}&v={gv}')[1]); LI(ana,idioma='pt',moeda='BRL')
# acesso
for who,cl,cd in(('estranho',xav,{404}),('leitor',lia,{403})):
    if cl is lia: sql(f"insert into gf_members values({gw},{uid[L]},'leitor',utc_timestamp())")
    cl.csrf('index.php?r=seguranca'); tk_=cl.csrf(); b_=sql('select * from gf_vehicle_logs;select * from gf_vehicles;select * from gf_vehicle_reminders'); st={cl.req('POST','index.php?r='+r_,{'e':gw,'v':gv,'id':i_,'version':1,'kind':'odometro','date':'2025-06-01','odometer':'14000','name':'x','tank':'9','_csrf':tk_}).st for r_,i_ in(('veiculo.salvar',0),('veiculo.salvar',gv),('veiculo.registrar',0),('veiculo.registrar',l1_),('veiculo.excluir-registro',l1_),('veiculo.restaurar-registro',l1_),('veiculo.lembrete-salvar',0),('veiculo.lembrete-salvar',rid),('veiculo.lembrete-excluir',rid),('administracao.servico',so))}|{cl.req('GET',LF(l1_)).st,cl.req('GET',f'index.php?r=veiculo.lembrete&e={gw}&id={rid}').st}
    ok(f'{who} não altera veículos',cd<=st<=cd|{404} and b_==sql('select * from gf_vehicle_logs;select * from gf_vehicles;select * from gf_vehicle_reminders'),st)
lia.get(VP+'&v='+gv); ok('leitor vê a média sem botões de edição','km/l' in lia.t and 'Novo abastecimento' not in lia.t and 'Editar dados' not in lia.t); sql(f"delete from gf_members where workspace_id={gw} and user_id={uid[L]}")
ana.get(f'index.php?r=veiculos&e=1&v={gv}'); s0=ana.st; ana.get(f'index.php?r=veiculo.registro&e=1&id={l1_}'); s1_=ana.st; ana.csrf('index.php?r=seguranca'); ana.post('veiculo.excluir-registro',{'e':1,'id':l1_,'version':1},follow=False); ok('veículo não aparece pelo número em outro espaço',(s0,s1_,ana.st)==(404,404,404),(s0,s1_,ana.st))
# tipos de serviço, idiomas e arquivar
TS=lambda **f:ana.post('administracao.servico',{'id':0,'version':0,**f},'index.php?r=administracao.servicos'); TS(name='Oil change'); ok('tipo padrão em outro idioma não duplica','Já existe' in ana.t); TS(name='Higienização'); sh_=sv('Higienização'); ok('tipo do administrador vale em todos os espaços',sh_!='' and 'Higienização' in ana.get(LF(0,'&tipo=manutencao')).t and sql("select workspace_id is null from gf_audit where action='sistema.servico' order by id desc limit 1")=='1'); TS(id=sh_,version=1,name='Limpeza interna'); TS(id=sh_,version=1,name='Outra'); ok('renomear tipo confere a versão',sv('Limpeza interna')==sh_ and 'Outra pessoa alterou' in ana.t); TS(id=so,version=1,toggle=1); ok('tipo arquivado some do formulário e fica no histórico','Troca de Óleo' not in ana.get(LF(0,'&tipo=manutencao')).t and 'Troca de Óleo' in ana.get(VP+'&v='+gv+'&ano=2025').t and 'Troca de Óleo' in ana.get(LF(l2_)).t)
LI(ana,idioma='en',moeda='BRL',visto='1'); ana.get(VP+'&v='+gv+'&ano=2025'); ok('veículos em inglês','Overall average' in ana.t and '9.2 km/l' in ana.t and 'Regular gasoline' in ana.t and 'Oil change' in ana.t); ab('2025-04-20','12,100',(G,'30.5','183.00'),full=1); ok('números em inglês',sql(f'select volume_ml from gf_vehicle_fuels where log_id={ul()}')=='30500',c1(ana.t)[:300]); LI(ana,idioma='es',moeda='BRL',visto='1'); ok('veículos em espanhol','Promedio general' in ana.get(VP+'&v='+gv).t); LI(ana,idioma='pt',moeda='BRL')
envia(ana,'cadastro.arquivar',{'what':'veiculo','id':gm,'version':1,'toggle':1},gw); reg(kind='odometro',date='2025-06-01',odometer='1',v=gm); ok('veículo arquivado não recebe registro','está arquivado' in ana.t)
# backup
VB=lambda w_:sql(f"select name,plate,tank_ml,archived from gf_vehicles where workspace_id={w_} order by name;select l.kind,l.date,l.odometer,l.amount_cents,l.full_tank,l.missed,l.place,(select group_concat(fuel,volume_ml,':',amount_cents order by fuel) from gf_vehicle_fuels f where f.log_id=l.id),(select group_concat(x.name,coalesce(x.std,'-'),coalesce(x.amount_cents,'-') order by x.name) from gf_vehicle_items x where x.log_id=l.id),(select sum(e.amount_cents) from gf_entries e where e.vehicle_log_id=l.id) from gf_vehicle_logs l where l.workspace_id={w_} and l.deleted_at is null order by l.date,l.odometer;select name,std,due_date,due_km,every_months,every_km,mail,mailed,done from gf_vehicle_reminders where workspace_id={w_} order by name,done"); unlock()
st,h,BV=raw(ana,'backup.baixar',{'e':gw,'current':PW[A],'_csrf':ana.csrf(f'index.php?r=backup&e={gw}')}); m=rest(ana,BV); ok('backup com veículos volta igual',m and VB(m.group(1))==VB(gw)!='',c1(ana.t)[:300]); unlock()
pv=json.loads(gzip.decompress(BV.split(b'\n',1)[1])); nw_=lambda:sql('select count(*) from gf_workspaces')
def muda(fn): d_=json.loads(json.dumps(pv)); fn(d_['tables']); return BV.split(b'\n',1)[0]+b'\n'+gzip.compress(json.dumps(d_).encode())
def velho(t_):
    for k_ in [k_ for k_ in t_ if k_.startswith('gf_vehicle')]: del t_[k_]
    for e_ in t_['gf_entries']: del e_['vehicle_log_id']
for nome,fn in(('valor do combustível trocado',lambda t_:t_['gf_vehicle_fuels'][0].update(amount_cents=1)),('valor da despesa trocado',lambda t_:t_['gf_vehicle_logs'][0].update(amount_cents=5)),('combustível inventado',lambda t_:t_['gf_vehicle_fuels'][0].update(fuel='<b>')),('tipo padrão inventado',lambda t_:t_['gf_vehicle_items'][0].update(std='<b>')),('lembrete sem data nem km',lambda t_:t_['gf_vehicle_reminders'][0].update(due_date=None,due_km=None)),('serviço acima do total',lambda t_:t_['gf_vehicle_items'][0].update(amount_cents=99999999)),('registro de veículo que não existe',lambda t_:t_['gf_vehicle_logs'][0].update(vehicle_id=999999)),('tanque zero',lambda t_:t_['gf_vehicles'][0].update(tank_ml=0))): n0=nw_(); rest(ana,muda(fn)); unlock(); ok('backup recusado: '+nome,nw_()==n0,c1(ana.t)[:200])
m=rest(ana,muda(velho)); ok('backup de antes dos veículos continua restaurável',m and sql(f'select count(*) from gf_vehicles where workspace_id={m.group(1)}')=='0' and sql(f'select sum(amount_cents) from gf_entries where workspace_id={m.group(1)}')==sql(f'select sum(amount_cents) from gf_entries where workspace_id={gw} and deleted_at is null'),c1(ana.t)[:300]); unlock()
gn=sql(f"select name from gf_workspaces where id={gw}"); ana.post('espaco.apagar-enviar',{'id':gw,'current':PW[A],'phrase':f'confirmo que quero apagar o espaço {gn}'},f'index.php?r=espaco.apagar&id={gw}'); ok('apagar o espaço leva os veículos junto',sql(f'select count(*) from gf_workspaces where id={gw}')=='0' and sql(f'select count(*) from gf_vehicles where workspace_id={gw}')=='0' and sql(f'select count(*) from gf_vehicle_reminders where workspace_id={gw}')=='0',c1(ana.t)[:300]); unlock()
# ---------- organizações
soltos=lambda:set(sh(PHP,'sh','-c',f'cd {ROOT}app/storage/backups; ls | grep -v index.php').stdout.split())-set(sql('select file from gf_backups union select file from gf_deleted_workspaces union select backup_file from gf_orgs where backup_file is not null').split()); sl0=soltos()
unlock(); OG=lambda o:f'index.php?r=organizacao&o={o}'; AU=lambda o:f'index.php?r=organizacao.auditoria&o={o}'
ana.post('organizacao.criar',{'name':'Serra & Cia','email':E,'current':PW[A]},'index.php?r=administracao'); oe=sql("select max(id) from gf_orgs")
ok('quem já tem conta entra na hora como administrador da organização','Organização criada' in ana.t and '<h1>Serra &amp; Cia</h1>' in ana.t and 'não esta organização' in ana.t,c1(ana.t)[:400])
ok('a organização nasce sem espaços e sem quem administra o sistema',sql(f'select group_concat(user_id,admin) from gf_org_members where org_id={oe}')==uid[E]+'1' and sql(f'select count(*) from gf_workspaces where org_id={oe}')=='0')
ana.post('organizacao.criar',{'name':'Sem senha','email':E},AD); ok('criar organização pede a senha','name="current"' in ana.t and sql("select count(*) from gf_orgs where name='Sem senha'")=='0')
edu.get('index.php?r=inicio'); ok('quem está em mais de uma organização escolhe antes','<h1>Organizações</h1>' in edu.t and 'Serra &amp; Cia' in edu.t and f'r=inicio&amp;o={oe}' in edu.t and 'r=mes&amp;' not in edu.t,c1(edu.t)[:500])
edu.post('espaco.criar',{'o':oe,'name':'Obra','kind':'negocio'},f'index.php?r=inicio&o={oe}'); se=sql(f'select max(id) from gf_workspaces where org_id={oe}'); ok('administrador da organização cria espaço sem convidar ninguém','Espaço criado' in edu.t and sql(f'select count(*) from gf_members where workspace_id={se}')=='0',c1(edu.t)[:300])
edu.get('index.php?r=inicio&o=1'); ok('cada organização mostra só os espaços dela','Obra' not in edu.t and 'name="kind"' not in edu.t and edu.get(f'index.php?r=inicio&o={oe}').t.count('<ul class="spaces">')==1 and 'Obra' in edu.t)
ok('espaço novo abre',edu.req('GET',f'index.php?r=mes&e={se}').st==200)
sql(f"insert into gf_accounts(workspace_id,kind,name,opening_cents,opening_date,updated_at) values({se},'dinheiro','Caixa',0,'2025-01-01',utc_timestamp())"); ce=sql(f'select max(id) from gf_accounts where workspace_id={se}'); ct=sql(f"select id from gf_categories where workspace_id={se} and type='despesa' limit 1")
anota(edu,'despesa','Cimento secreto','1.234,00','2025-03-06','c'+ce,ct,se); ok('lança na organização nova',sql(f"select count(*) from gf_entries where workspace_id={se} and description='Cimento secreto'")=='1',c1(edu.t)[:300])
# quem administra o sistema não entra
ok('administrador do sistema não abre espaço de organização em que não está',{ana.req('GET',f'index.php?r={r_}&{k_}={se}').st for r_,k_ in(('mes','e'),('espaco','id'),('espaco.registro','id'),('espaco.apagar','id'),('relatorios','e'),('backup','e'),('contas','e'),('cartoes','e'),('cadastros','e'),('emprestimos','e'),('investimentos','e'),('importar','e'))}=={404})
ok('nem a lista de espaços dela',ana.req('GET',f'index.php?r=inicio&o={oe}').st==404 and 'Obra' not in ana.get(OG(oe)).t and 'Obra' not in ana.get(AD).t)
deny(ana,'administrador do sistema (fora da organização)','espaco.criar',{'o':oe,'name':'z','kind':'casa'},[404]); deny(ana,'administrador do sistema (fora da organização)','organizacao.backups',{'o':oe,f'cada[{se}]':'nao'},[404]); deny(ana,'administrador do sistema (fora da organização)','espaco.incluir',{'id':se,'user':uid[A],'role':'leitor'},[404])
ana.get(AU(oe)); ok('auditoria: administrador do sistema vê quem fez, sem o dado financeiro','Corrente verificada' in ana.t and 'Edu Prado' in ana.t and 'dado financeiro' in ana.t and 'Cimento' not in ana.t and '1.234' not in ana.t,c1(ana.t)[:500])
edu.get(AU(oe)); ok('auditoria: administrador da organização vê o detalhe','Cimento secreto' in edu.t and 'dado financeiro' not in edu.t)
ok('auditoria: nem as páginas mais antigas mostram o dado','Cimento' not in ana.get(AU(oe)+'&antes=9999').t and 'dado financeiro' in ana.t)
ana.get(AU(0)); ok('auditoria do sistema tem corrente própria','Corrente verificada' in ana.t and 'Auditoria do sistema' in ana.t)
ok('auditoria de outra organização ou do sistema não abre',[(edu.req('GET',AU(o)).st) for o in(0,1,ox,99999)]==[404]*4 and [(xav.req('GET',AU(o)).st) for o in(0,1,oe)]==[404]*3 and lia.req('GET',AU(1)).st==404)
# estranhos e membros comuns
for cl,who,cd in((xav,'administrador de outra organização',404),(lia,'quem não está na organização',404)):
    ok(f'{who} não abre a página dela',cl.req('GET',OG(oe)).st==cd and cl.req('GET',f'index.php?r=inicio&o={oe}').st==cd)
    for r_,f_ in(('organizacao.salvar',{'name':'invadida','version':1}),('organizacao.pessoa',{'email':L,'role':'membro'}),('organizacao.papel',{'user':uid[E],'role':'membro'}),('organizacao.remover',{'user':uid[E]}),('organizacao.backups',{f'cada[{se}]':'nao'}),('organizacao.selo',{'ligar':1}),('organizacao.selo-enviar',{}),('espaco.criar',{'name':'z','kind':'casa'}),
        ('organizacao.criar',{'name':'z','email':E,'current':'x'}),('administracao.suspender',{}),('administracao.excluir-enviar',{}),('administracao.restaurar-enviar',{}),('administracao.descartar-enviar',{})): deny(cl,who,r_,{'o':oe,**f_},[404])
for r_,f_ in(('organizacao.criar',{'name':'z','email':E,'current':PW[E]}),('administracao.suspender',{'current':PW[E]}),('administracao.excluir-enviar',{'current':PW[E],'phrase':'confirmo que quero excluir a organização Serra & Cia'})): deny(edu,'administrador da organização',r_,{'o':oe,**f_},[404])
deny(edu,'único administrador se rebaixando','organizacao.papel',{'o':oe,'user':uid[E],'role':'membro'},[303]); deny(edu,'único administrador saindo','organizacao.remover',{'o':oe,'user':uid[E]},[303])
# pessoas
MAIL.clear(); unlock(); edu.post('organizacao.pessoa',{'o':oe,'email':L,'role':'membro'},OG(oe)); ok('administrador da organização convida, sem saber quem tem conta','Convite enviado' in edu.t and len(MAIL)==1 and sql(f'select count(*) from gf_org_members where org_id={oe}')=='1',c1(edu.t)[:300]); i_=sql(f'select id from gf_invites where org_id={oe}')
lia.get('index.php?r=inicio'); ok('convite para a organização aparece em Meus espaços','convidou você para a organização' in lia.t and 'Serra &amp; Cia' in lia.t); xav.csrf('index.php?r=seguranca'); ok('convite de outra pessoa não serve pelo número',xav.post('convite.aceitar',{'id':i_},follow=False).st==403)
lia.post('convite.aceitar',{'id':i_},'index.php?r=inicio'); ok('entrar na organização não dá acesso aos espaços','ainda não tem acesso a nenhum espaço' in lia.t and lia.req('GET',f'index.php?r=mes&e={se}').st==404,c1(lia.t)[:300])
for r_,f_ in(('organizacao.salvar',{'name':'invadida','version':1}),('organizacao.papel',{'user':uid[L],'role':'admin','current':PW[L]}),('organizacao.remover',{'user':uid[E]}),('espaco.criar',{'name':'z','kind':'casa'})): deny(lia,'membro da organização',r_,{'o':oe,**f_},[404])
ok('membro não abre a página da organização',lia.req('GET',OG(oe)).st==404 and 'name="kind"' not in lia.get(f'index.php?r=inicio&o={oe}').t)
edu.post('espaco.incluir',{'id':se,'user':uid[L],'role':'leitor'},f'index.php?r=espaco&id={se}'); ok('administrador dá acesso ao espaço sem convite','Acesso liberado' in edu.t and lia.req('GET',f'index.php?r=mes&e={se}').st==200,c1(edu.t)[:300])
deny(edu,'administrador','espaco.incluir',{'id':se,'user':uid[X],'role':'leitor'},[404]); deny(edu,'administrador (repetido)','espaco.incluir',{'id':se,'user':uid[L],'role':'editor'},[303]); deny(lia,'leitor','espaco.incluir',{'id':se,'user':uid[E],'role':'admin'},[403]); deny(lia,'leitor','espaco.apagar-enviar',{'id':se,'current':PW[L],'phrase':'confirmo que quero apagar o espaço Obra'},[403])
sql(f"update gf_members set role='admin' where workspace_id={se} and user_id={uid[L]}"); deny(lia,'administrador só do espaço','espaco.apagar-enviar',{'id':se,'current':PW[L],'phrase':'confirmo que quero apagar o espaço Obra'},[403]); deny(lia,'administrador só do espaço','espaco.papel',{'id':se,'user':uid[E],'role':'leitor'},[303])
unlock(); lia.post('espaco.convidar',{'id':se,'email':X,'role':'leitor'},f'index.php?r=espaco&id={se}'); edu.post('espaco.papel',{'id':se,'user':uid[L],'role':'leitor'},f'index.php?r=espaco&id={se}'); ok('convite de quem perde o papel cai',sql(f'select count(*) from gf_invites where org_id={oe}')=='0' and 'Papel alterado' in edu.t)
edu.post('organizacao.papel',{'o':oe,'user':uid[L],'role':'admin'},OG(oe)); ok('tornar administrador pede a senha','name="current"' in edu.t and sql(f'select admin from gf_org_members where org_id={oe} and user_id={uid[L]}')=='0'); edu.post('organizacao.papel',{'o':oe,'user':uid[L],'role':'admin','current':PW[E]},OG(oe)); ok('pode haver mais de um administrador','Papel alterado' in edu.t and lia.req('GET',OG(oe)).st==200)
lia.post('organizacao.papel',{'o':oe,'user':uid[L],'role':'membro'},OG(oe)); ok('deixar de administrar mantém o papel no espaço',lia.req('GET',OG(oe)).st==404 and lia.req('GET',f'index.php?r=mes&e={se}').st==200)
edu.get(OG(oe)); v_=re.search(r'name="version" value="(\d+)"',edu.t).group(1); edu.post('organizacao.salvar',{'o':oe,'name':'Serra Nova','version':v_}); ok('administrador renomeia a organização','Nome salvo' in edu.t and sql(f'select name from gf_orgs where id={oe}')=='Serra Nova'); edu.post('organizacao.salvar',{'o':oe,'name':'Outro','version':v_}); ok('duas trocas de nome ao mesmo tempo: a segunda é avisada','Outra pessoa alterou' in edu.t)
# ---------- auditoria encadeada
def chain(o,cl=None): cl=cl or ana; cl.get(AU(o)); return 'Corrente verificada' in cl.t
def why(o): ana.get(AU(o)); m_=re.search(r'não confere\.</strong> (.*?)</p>',ana.t); return c1(m_.group(1)) if m_ else 'confere'
ok('depois de todos os testes, as correntes conferem',{o:why(o) for o in(0,1,ox,oe)}=={o:'confere' for o in(0,1,ox,oe)},{o:why(o) for o in(0,1,ox,oe)})
def php(code): r=sh(PHP,'php','-r',f"require '{ROOT}app/vendor/autoload.php';{code}"); assert r.returncode==0,r.stdout+r.stderr; return r.stdout
SEAL=lambda cl,o:re.search(r'id="selo" class="break">([^<]+)',cl.get(AU(o)).t).group(1); sf=ROOT+f'app/storage/auditoria/{oe}.txt'
s1_=SEAL(edu,oe); hd=sql(f'select seq,hash from gf_audit_heads where org_id={oe}').split('\t'); ok('selo traz a organização, o número e o código do último registro',s1_==f'{oe}.{hd[0]}.{hd[1]}'); ok('cópia do último código fica fora do banco e da web',sh(PHP,'cat',sf).stdout==' '.join(hd) and (KIND!='apache' or C().req('GET',f'app/storage/auditoria/{oe}.txt').st in(403,404)),sh(PHP,'cat',sf).stdout)
conf=lambda cl,o,s_:c1(cl.post('organizacao.conferir',{'o':o,'selo':s_},AU(o)).t)
ok('selo confere, também com espaços','O selo confere' in conf(edu,oe,s1_) and 'O selo confere' in conf(ana,oe,f' {s1_[:20]} {s1_[20:]} ')); ok('selo errado, cortado ou de outra organização é recusado','não bate' in conf(edu,oe,s1_[:-1]+('0' if s1_[-1]!='0' else '1')) and 'incompleto' in conf(edu,oe,s1_[:-3]) and 'outra auditoria' in conf(ana,1,s1_))
BK=f'create or replace table t_a as select * from gf_audit where org_id={oe}; create or replace table t_h as select * from gf_audit_heads where org_id={oe};'; RS=f'delete from gf_audit where org_id={oe}; delete from gf_audit_heads where org_id={oe}; insert into gf_audit select * from t_a; insert into gf_audit_heads select * from t_h;'
last=int(hd[0]); mid_=last//2; W=f'where org_id={oe} and seq'; fin=sql(f"select seq from gf_audit where org_id={oe} and details like '%Cimento secreto%' limit 1"); sql(BK)
HD=f"update gf_audit_heads h join (select seq,hash from gf_audit {W}<={last-2} order by seq desc limit 1) a set h.seq=a.seq,h.hash=a.hash where h.org_id={oe}"
for nome,q_,frase in(('mudar o detalhe',f"update gf_audit set details='outro' {W}={mid_}",'O registro foi alterado'),('mudar o autor',f"update gf_audit set user_name='Outro' {W}={mid_}",'O registro foi alterado'),('mudar a data',f"update gf_audit set created_at=created_at-interval 1 day {W}={mid_}",'O registro foi alterado'),('mudar o IP',f"update gf_audit set ip='1.1.1.1' {W}={mid_}",'O registro foi alterado'),
    ('mudar a ação',f"update gf_audit set action='conta.criada' {W}={mid_}",'O registro foi alterado'),('mudar o espaço',f"update gf_audit set workspace_id=999 {W}={mid_}",'O registro foi alterado'),('apagar um registro',f"delete from gf_audit {W}={mid_}",'Falta um registro'),('apagar e renumerar',f"delete from gf_audit {W}={mid_}; update gf_audit set seq=seq-1 {W}>{mid_} order by seq",'O registro foi alterado'),
    ('trocar a ordem',f"update gf_audit set seq=999999 {W}={mid_}; update gf_audit set seq={mid_} {W}={mid_+1}; update gf_audit set seq={mid_+1} {W}=999999",'O registro foi alterado'),('inserir no fim',f"insert into gf_audit(org_id,seq,user_name,action,details,ip,created_at,salt,details_hash,hash) select org_id,{last+1},user_name,action,details,ip,created_at,salt,details_hash,hash from t_a where seq={last}",'O registro foi alterado'),
    ('inserir fora da corrente',f"insert into gf_audit(org_id,user_name,action,details,ip,created_at) values({oe},'z','conta.criada','z','',utc_timestamp())",'fora da corrente'),('apagar os mais novos',f"delete from gf_audit {W}>{last-2}",'mais novos foram apagados'),('apagar os mais novos e voltar o contador',f"delete from gf_audit {W}>{last-2}; {HD}",'mais novos foram apagados'),
    ('esconder o detalhe financeiro',f"update gf_audit set details=null,salt=null {W}={fin}",'detalhe do registro foi apagado'),('esconder o detalhe de uma permissão',f"update gf_audit set details=null,salt=null {W}=1",'detalhe do registro foi apagado'),('apagar tudo',f"delete from gf_audit where org_id={oe}; delete from gf_audit_heads where org_id={oe}",'mais novos foram apagados')):
    sql(q_); w_=why(oe); ok('auditoria acusa: '+nome,frase in w_ and 'id="selo"' not in ana.t,w_); sql(RS)
ok('desfeita a adulteração, volta a conferir',chain(oe))
# voltar o contador e esperar registros novos por cima também aparece
ren=lambda x_:(edu.get(OG(oe)),edu.post('organizacao.salvar',{'o':oe,'name':x_,'version':re.search(r'name="version" value="(\d+)"',edu.t).group(1)}))
sql(f"delete from gf_audit {W}>{last-2}; {HD}"); [ren(f'Serra {k_}') for k_ in range(5)]; w_=why(oe); ok('auditoria acusa: apagar os mais novos e deixar outros ocuparem o lugar','selo guardado no servidor' in w_ and sh(PHP,'cat',sf).stdout==' '.join(hd),(w_,sh(PHP,'cat',sf).stdout)); ok('selo antigo também acusa','não bate' in conf(edu,oe,s1_)); sql(RS); ok('com os registros certos de volta, confere',chain(oe),why(oe))
# repetir a migração não legitima registro de fora nem refaz a corrente
sql(f"insert into gf_audit(org_id,user_name,action,details,ip,created_at) values({oe},'z','conta.criada','z','',utc_timestamp()); delete from gf_migrations where version>=15"); ana.get('index.php?r=inicio'); ok('repetir a migração não aceita registro de fora','fora da corrente' in why(oe),why(oe)); sql(RS)
sql(f"update gf_audit set seq=null,hash=null {W}>0; update gf_audit set details='trocado' where org_id={oe} and details like '%Cimento secreto%'; delete from gf_audit_heads where org_id={oe}; delete from gf_migrations where version>=15"); ana.get('index.php?r=inicio'); w1=why(oe); ren('Serra Y'); ok('usar a migração para refazer a corrente não esconde a troca','selo guardado no servidor' in w1 and 'selo guardado no servidor' in why(oe),(w1,why(oe))); sql(RS)
# quem tem o banco e o config.php refaz a corrente; só o selo de fora acusa
sh(PHP,'cp','-p',sf,'/tmp/selo'); php(f"$a=new ReflectionClass('Gf\\Audit');$h='';foreach(Gf\\Db::all('SELECT * FROM gf_audit WHERE org_id={oe} ORDER BY seq') as $r){{if($r['seq']=={fin})$r['details']='forjado';$l=$a->getMethod('link')->invoke(null,$r,$h);$h=$l['hash'];Gf\\Db::run('UPDATE gf_audit SET details=?,salt=?,details_hash=?,hash=? WHERE id=?',[$r['details'],$l['salt'],$l['details_hash'],$h,$r['id']]);}}Gf\\Db::run('UPDATE gf_audit_heads SET hash=? WHERE org_id={oe}',[$h]);"); sh(PHP,'rm',sf)
ok('com a chave e os arquivos dá para refazer a corrente, e o selo guardado fora acusa',chain(oe) and 'não bate' in conf(edu,oe,s1_)); sql(RS); sh(PHP,'cp','-p','/tmp/selo',sf); ok('selo antigo confere de novo','O selo confere' in conf(edu,oe,s1_)); sql('drop table t_a; drop table t_h')
# registros simultâneos
unlock(); q0=int(sql(f'select seq from gf_audit_heads where org_id={oe}')); lia_tk=None; sql(f"update gf_members set role='editor' where workspace_id={se} and user_id={uid[L]}")
def par(i):
    z=C(); z.ck=dict([edu,lia][i%2].ck); return z.req('POST','index.php?r=lancamento.criar',{'_csrf':tks[i%2],'e':se,'type':'despesa','description':f'Par {i}','amount':'1,00','date':'2025-03-06','where':'c'+ce,'category':ct,'paid':'1'}).st
tks=[cl.csrf(f'index.php?r=contas&e={se}') for cl in(edu,lia)]
with ThreadPoolExecutor(12) as p: st=list(p.map(par,range(60)))
ok('60 registros ao mesmo tempo formam uma corrente só',set(st)=={303} and int(sql(f'select seq from gf_audit_heads where org_id={oe}'))==q0+60 and chain(oe),(set(st),q0,sql(f'select seq from gf_audit_heads where org_id={oe}'),why(oe)))
ok('a cópia fora do banco acompanha',sh(PHP,'cat',sf).stdout.split()[0]==str(q0+60),sh(PHP,'cat',sf).stdout)
# apagar um espaço apaga os detalhes financeiros e a corrente segue
edu.post('espaco.criar',{'o':oe,'name':'Passageiro','kind':'casa'},f'index.php?r=inicio&o={oe}'); sp=sql(f'select max(id) from gf_workspaces where org_id={oe}'); sql(f"insert into gf_accounts(workspace_id,kind,name,opening_cents,opening_date,updated_at) values({sp},'dinheiro','Caixa',0,'2025-01-01',utc_timestamp())"); anota(edu,'despesa','Telha rara','9,00','2025-03-06','c'+sql(f'select max(id) from gf_accounts where workspace_id={sp}'),sql(f"select id from gf_categories where workspace_id={sp} and type='despesa' limit 1"),sp)
edu.post('espaco.apagar-enviar',{'id':sp,'current':PW[E],'phrase':'confirmo que quero apagar o espaço Passageiro'},f'index.php?r=espaco.apagar&id={sp}'); edu.get(AU(oe)); ok('apagar o espaço tira o detalhe financeiro e a corrente continua','Corrente verificada' in edu.t and 'apagado com o espaço' in edu.t and 'Telha' not in edu.t and 'Telha' not in sql('select details from gf_audit where details is not null') and 'Passageiro' in edu.t,c1(edu.t)[:500])
edu.get('index.php?r=restaurar'); ok('administrador da organização vê o último backup do espaço apagado, e o de outra não','Passageiro' in edu.t and 'Obra' not in xav.get('index.php?r=restaurar').t and 'Passageiro' not in xav.t); edu.csrf(OG(oe)); ok('mas não o exclui',edu.req('POST','index.php?r=administracao.backup-excluir',{'_csrf':edu.csrf(),'id':sql(f'select id from gf_deleted_workspaces where org_id={oe}')}).st==404)
# ---------- selo por e-mail
sql(f'update gf_orgs set seal_mail=1,seal_at=null where id={oe}'); MAIL.clear(); C().req('GET',CR); time.sleep(.6); hd=sql(f'select seq,hash from gf_audit_heads where org_id={oe}').split('\t'); ok('selo semanal vai para quem administra a organização',len(MAIL)==1 and E in MAIL[0] and f'{oe}.{hd[0]}.{hd[1]}' in mailtext().replace('=\n','') and '.tst' not in MAIL[0],(len(MAIL),MAIL[-1:]))
C().req('GET',CR); time.sleep(.4); ok('e não se repete na mesma semana',len(MAIL)==1); sql(f'update gf_orgs set seal_at=utc_timestamp()-interval 8 day where id={oe}; create table t_a as select id,user_name from gf_audit where org_id={oe} and seq=2; update gf_audit set user_name=\'Falso\' where org_id={oe} and seq=2'); C().req('GET',CR); time.sleep(.6); ok('com a corrente quebrada, o e-mail avisa',len(MAIL)==2 and 'encontrou um problema' in mailtext() and hd[1] not in mailtext(),MAIL[-1:]); sql(f'update gf_audit a join t_a t on t.id=a.id set a.user_name=t.user_name; drop table t_a')
edu.post('organizacao.selo',{'o':oe},OG(oe)); ok('administrador desliga o selo por e-mail','Envio do selo desligado' in edu.t and sql(f'select seal_mail from gf_orgs where id={oe}')=='0')
# ---------- filtros e CSV da auditoria
FL=lambda cl,**x:c1(cl.get(AU(oe)+'&'+U.urlencode(x)).t.split('class="filters"')[1].split('</form>')[1]); hj=str(HOJE); on=str(HOJE-DT.timedelta(1)); am=str(HOJE+DT.timedelta(1))
t_=FL(edu,pessoa=uid[A]); ok('filtra por pessoa','Ana Alves' in t_ and re.search(r'\d\d:\d\d Edu Prado',t_) is None and 'Corrente verificada' not in edu.t,t_[:300]); t_=FL(edu,espaco=se); ok('filtra por espaço','Obra Lançou' in t_ and 'Passageiro' not in t_ and 'Cimento secreto' in edu.req('GET',f'index.php?r=organizacao.csv&o={oe}&espaco={se}').t and 'Criou a organização' not in edu.t); ok('filtra por período',all('Edu Prado' in FL(edu,**x) for x in({'de':hj},{'ate':hj},{'de':hj,'ate':hj})) and 'Nenhum registro' in FL(edu,ate=on) and 'Nenhum registro' in FL(edu,de=am))
ok('filtro inventado não quebra nem vaza',{edu.req('GET',AU(oe)+q_).st for q_ in('&pessoa=x','&espaco=1','&de=2026-02-31','&de[]=a','&ate=%27','&pessoa=-1')}=={200} and 'Nenhum registro' in FL(edu,espaco=1)); edu.get(AU(oe)); ok('espaço apagado continua no filtro com o nome','>Passageiro</option>' in edu.t); ok('página seguinte mantém o filtro',re.search(r'antes=\d+&amp;espaco='+se,edu.get(AU(oe)+'&espaco='+se).t) is not None)
CS=lambda o,q_='':f'index.php?r=organizacao.csv&o={o}{q_}'; edu.req('GET',CS(oe)); lin=edu.t.lstrip('\ufeff').strip().split('\r\n'); hd=sql(f'select seq,hash from gf_audit_heads where org_id={oe}').split('\t'); ok('CSV traz todos os registros, com os códigos','text/csv' in edu.h['Content-Type'] and len(lin)==int(hd[0])+1 and hd[1] in lin[1] and 'Cimento secreto' in edu.t,(len(lin),hd,lin[:2]))
ana.req('GET',CS(oe)); ok('CSV de quem só administra o sistema vem sem dado financeiro',ana.st==200 and 'Cimento' not in ana.t and '1.234' not in ana.t and 'dado financeiro' in ana.t); ok('CSV respeita o filtro',len(edu.req('GET',CS(oe,f'&pessoa={uid[A]}')).t.strip().split('\r\n'))==1+int(sql(f'select count(*) from gf_audit where org_id={oe} and user_id={uid[A]}')))
ok('CSV e carimbos de outra organização não abrem',{cl.req('GET',f'index.php?r={r_}&o={o}&n=1').st for r_ in('organizacao.csv','organizacao.carimbos','organizacao.carimbo') for cl,o in((xav,oe),(lia,oe),(edu,1),(edu,0))}=={404})
# ---------- carimbo de tempo
nst=lambda o=None:sql('select count(*) from gf_audit_stamps'+(f' where org_id={o}' if o is not None else '')); deny(edu,'administrador da organização','administracao.carimbo',{'ligar':1},[404])
C().req('GET',CR); time.sleep(.3); ok('carimbo desligado não chama o serviço',not TSQ and nst()=='0'); TSA[0]=lambda q:b''; ana.post('administracao.carimbo',{'ligar':1},AD); C().req('GET',CR); time.sleep(.5); ok('serviço fora do ar aparece no painel e não insiste','não respondeu' in ana.get(AD).t and nst()=='0' and len(TSQ)==1,(len(TSQ),nst()))
def tenta(fn): TSA[0]=fn; sql(f"update gf_audit_heads set stamp_tried_at=utc_timestamp() where org_id<>{oe}; update gf_audit_heads set stamp_tried_at=null where org_id={oe}"); C().req('GET',CR); time.sleep(.5); return nst(oe),ana.get(AD).t
outra=autoridade('outra'); subprocess.run(['docker','cp','-q',f'{TD}/outrar.pem',f'{PHP}:/usr/lib/ssl/certs/'+ossl('x509','-in','outrar.pem','-noout','-hash').decode().strip()+'.0']); sh(PHP,'sh','-c','chmod -R a+rX /usr/lib/ssl/certs/')  # nem com a raiz dela aceita pelo servidor
velha=TSQ[0][0]; ok('resposta de outra autoridade, de outro pedido, mexida ou sem sentido é recusada',all(tenta(fn)[0]=='0' and 'não é válida' in ana.t for fn in(outra,lambda q:certa(velha),lambda q:certa(q)[:-9]+b'123456789',lambda q:b'lixo',lambda q:b'\x30\x84\xff\xff\xff\xff',lambda q:b'\x30'*5000)),(nst(oe),c1(ana.t)[-900:]))
ok('recusa do serviço é entendida',tenta(lambda q:bytes.fromhex('30053003020102'))[0]=='0' and 'recusou' in ana.t,c1(ana.t)[-900:]); q0=len(TSQ); ok('carimbo guardado e aviso de falha some',tenta(certa)[0]=='1' and 'tentativa falhou' not in ana.t,c1(ana.t)[-900:])
q_,hh=TSQ[-1]; hd=sql(f'select s.seq,a.hash,s.at from gf_audit_stamps s join gf_audit a on a.org_id=s.org_id and a.seq=s.seq where s.org_id={oe}').split('\t'); selo=f'{oe}.{hd[0]}.{hd[1]}'; ok('o serviço recebe só o resumo do selo',hashlib.sha256(selo.encode()).digest() in q_ and len(q_)<90 and selo.encode() not in q_ and hh.get('User-Agent')=='gerenciador-financeiro' and 'exemplo' not in str(hh.get('Referer','')),(len(q_),hh))
edu.get(AU(oe)); ok('auditoria mostra o carimbo e continua conferindo','Corrente verificada' in edu.t and 'O carimbo mais novo é de' in edu.t); CB_=f'index.php?r=organizacao.carimbos&o={oe}'; edu.get(CB_); ok('página de carimbos confere a assinatura e mostra o selo','<td>Confere</td>' in edu.t and selo in edu.t,c1(edu.t)[:500])
cr=http.client.HTTPConnection('127.0.0.1',PORT); cr.request('GET',B+f'index.php?r=organizacao.carimbo&o={oe}&n={hd[0]}',headers={'Host':'exemplo.test','X-Forwarded-Proto':'https','User-Agent':'teste','Cookie':'; '.join(f'{k}={v}' for k,v in edu.ck.items())}); open(TD+'/b.tst','wb').write(cr.getresponse().read()); open(TD+'/b.txt','w').write(selo); ok('o arquivo baixado confere em outro programa',b'OK' in subprocess.run(['openssl','ts','-verify','-data','b.txt','-in','b.tst','-token_in','-CAfile','certar.pem'],cwd=TD,capture_output=True).stdout)
# o e-mail semanal leva o carimbo mais novo e o código que ele assinou, também quando já há registros depois dele
import email,email.policy
def semanal(): sql(f'update gf_orgs set seal_mail=1,seal_at=null where id={oe}'); MAIL.clear(); C().req('GET',CR); time.sleep(.6); sql(f'update gf_orgs set seal_mail=0 where id={oe}'); return [email.message_from_bytes(m.encode(),policy=email.policy.default) for m in MAIL]
ren('Serra com carimbo'); m_=semanal(); h2=sql(f'select seq,hash from gf_audit_heads where org_id={oe}').split('\t'); tx=m_[0].get_body().get_content() if m_ else ''; an=list(m_[0].iter_attachments()) if m_ else []
ok('selo semanal leva o carimbo mais novo, com o código que ele assinou',len(m_)==1 and [a.get_filename() for a in an]==[f'carimbo-{oe}-{hd[0]}.tst'] and an[0].get_content()==open(TD+'/b.tst','rb').read() and h2[0]!=hd[0] and f'{oe}.{h2[0]}.{h2[1]}' in tx and selo in tx and 'carimbo de tempo de' in tx,(tx,an,h2,hd))
# enviar agora: só para quem pediu, com o semanal desligado, sem mudar a data dele
q1=sql(f'select seal_mail,seal_at,(select count(*) from gf_audit where org_id={oe}) from gf_orgs where id={oe}'); MAIL.clear(); edu.post('organizacao.selo-enviar',{'o':oe},OG(oe)); m_=[email.message_from_bytes(m.encode(),policy=email.policy.default) for m in MAIL]
ok('enviar agora manda só para quem pediu e não mexe no semanal',f'E-mail enviado para {E}' in edu.t and len(m_)==1 and m_[0]['To']==E and f'{oe}.{h2[0]}.{h2[1]}' in m_[0].get_body().get_content() and 'Você pediu este envio' in m_[0].get_body().get_content() and len(list(m_[0].iter_attachments()))==1 and sql(f'select seal_mail,seal_at,(select count(*) from gf_audit where org_id={oe}) from gf_orgs where id={oe}')==q1,(c1(edu.t)[:300],MAIL))
RECUSA.append(1); edu.post('organizacao.selo-enviar',{'o':oe},OG(oe)); RECUSA.clear(); ok('enviar agora avisa quando o e-mail não sai','O e-mail não foi enviado' in edu.t and len(MAIL)==1,c1(edu.t)[:300]); ok('botão de enviar agora não aparece para quem só administra o sistema','selo-enviar' not in ana.get(OG(oe)).t and 'selo-enviar' in edu.get(OG(oe)).t); deny(ana,'administrador do sistema fora da organização','organizacao.selo-enviar',{'o':oe},[404])
sql(f'update gf_audit_stamps set at=at-interval 2 day where org_id={oe}'); m_=semanal(); ok('com carimbo que não confere, o e-mail avisa e vai sem anexo',len(m_)==1 and 'encontrou um problema' in m_[0].get_body().get_content() and not list(m_[0].iter_attachments()),MAIL); sql(f'update gf_audit_stamps set at=at+interval 2 day where org_id={oe}')
C().req('GET',CR); time.sleep(.3); n1=len(TSQ); C().req('GET',CR); time.sleep(.3); ok('no mesmo dia não repete',nst(oe)=='1' and len(TSQ)==n1); sql(f"update gf_audit_stamps set at=at - interval 2 day where org_id={oe}"); ok('mudar a data do carimbo no banco aparece','carimbo de tempo' in why(oe) and 'Não confere' in ana.get(CB_).t,why(oe)); sql(f"update gf_audit_stamps set at=at + interval 2 day where org_id={oe}"); ok('desfeito, confere',chain(oe))
# quem refaz a corrente com a chave é pego pelo carimbo, mesmo sem o arquivo do servidor
sql(BK); sh(PHP,'cp','-p',sf,'/tmp/selo'); php(f"$a=new ReflectionClass('Gf\\Audit');$h='';foreach(Gf\\Db::all('SELECT * FROM gf_audit WHERE org_id={oe} ORDER BY seq') as $r){{$l=$a->getMethod('link')->invoke(null,['details'=>$r['details']??'x']+$r,$h);$h=$l['hash'];Gf\\Db::run('UPDATE gf_audit SET details=?,salt=?,details_hash=?,hash=? WHERE id=?',[$r['details']??'x',$l['salt'],$l['details_hash'],$h,$r['id']]);}}Gf\\Db::run('UPDATE gf_audit_heads SET hash=? WHERE org_id={oe}',[$h]);"); sh(PHP,'rm',sf); w_=why(oe); sql(f"delete from gf_audit where org_id={oe}; delete from gf_audit_heads where org_id={oe}; insert into gf_audit select * from t_a; insert into gf_audit_heads select * from t_h; drop table t_a; drop table t_h"); sh(PHP,'cp','-p','/tmp/selo',sf); ok('corrente refeita com a chave não passa pelo carimbo','carimbo de tempo' in w_ and chain(oe),(w_,why(oe)))
r=sh(PHP,'php','-r',f"require '{ROOT}app/vendor/autoload.php';Gf\\Config::use([]);$c=new ReflectionClass('Gf\\Stamp');$t=base64_decode(stream_get_contents(STDIN));echo $c->getMethod('info')->invoke(null,$t)['at'],' ',$c->getMethod('signed')->invoke(null,$t);",inp=open('tests/carimbo-digicert.txt').read()); ok('carimbo de verdade da DigiCert confere com a raiz que vai no sistema',r.stdout=='2025-09-16 08:15:52 ok',r.stdout+r.stderr)
ok('nenhum arquivo temporário sobra',sh(PHP,'sh','-c','ls /tmp | grep -c gfc').stdout.strip()=='0'); ana.post('administracao.carimbo',{},AD); ok('desligar fica na auditoria do sistema','Carimbo de tempo desligado' in ana.t and 'Desligou o carimbo de tempo' in ana.get(AU(0)).t)
# ---------- sair e remover
unlock(); edu.post('espaco.criar',{'o':oe,'name':'Outro','kind':'casa'},f'index.php?r=inicio&o={oe}'); s2=sql(f'select max(id) from gf_workspaces where org_id={oe}'); edu.post('espaco.convidar',{'id':s2,'email':L,'role':'leitor'},f'index.php?r=espaco&id={s2}'); iv=sql(f'select id from gf_invites where workspace_id={s2}'); edu.post('organizacao.remover',{'o':oe,'user':uid[L]},OG(oe)); ok('remover da organização tira de todos os espaços e cancela os convites para a pessoa','Pessoa removida' in edu.t and iv and sql(f"select (select count(*) from gf_invites where org_id={oe})+(select count(*) from gf_members where workspace_id={se})")=='0' and {lia.req('GET',f'index.php?r=mes&e={se}').st,lia.req('GET',f'index.php?r=inicio&o={oe}').st,lia.req('POST','index.php?r=convite.aceitar',{'_csrf':lia.csrf('index.php?r=seguranca'),'id':iv}).st}=={404} and lia.req('GET','index.php?r=mes&e=1').st==200)
ana.post('organizacao.pessoa',{'o':oe,'email':L,'role':'membro'},OG(oe)); ok('administrador do sistema põe na hora quem já tem conta','Pessoa adicionada' in ana.t and lia.req('GET',f'index.php?r=inicio&o={oe}').st==200); lia.post('organizacao.remover',{'o':oe,'user':uid[L]},f'index.php?r=inicio&o={oe}'); ok('a pessoa sai sozinha','Você saiu da organização' in lia.t and sql(f'select count(*) from gf_org_members where org_id={oe}')=='1')
ana.post('organizacao.pessoa',{'o':oe,'email':L,'role':'membro'},OG(oe)); edu.post('espaco.incluir',{'id':se,'user':uid[L],'role':'editor'},f'index.php?r=espaco&id={se}')
ana.post('organizacao.pessoa',{'o':oe,'email':A,'role':'admin'},OG(oe)); ok('administrador do sistema só entra com a senha','name="current"' in ana.t and ana.req('GET',f'index.php?r=mes&e={se}').st==404); ana.post('organizacao.pessoa',{'o':oe,'email':A,'role':'admin','current':PW[A]},OG(oe)); ok('e a entrada fica na auditoria da organização',ana.req('GET',f'index.php?r=mes&e={se}').st==200 and 'Ana Alves: admin' in edu.get(AU(oe)).t); ana.post('organizacao.remover',{'o':oe,'user':uid[A]},OG(oe)); ok('ao sair, perde o acesso',ana.req('GET',f'index.php?r=mes&e={se}').st==404)
sql(f"update gf_workspaces set name='x' where id={s2}"); edu.post('espaco.apagar-enviar',{'id':s2,'current':PW[E],'phrase':'confirmo que quero apagar o espaço x'},f'index.php?r=espaco.apagar&id={s2}'); ok('espaço sem lançamentos também se apaga',sql(f'select count(*) from gf_workspaces where id={s2}')=='0',c1(edu.t)[:300])
# ---------- suspender
unlock(); ana.post('administracao.suspender',{'o':oe},OG(oe)); ok('suspender pede a senha','name="current"' in ana.t and sql(f'select suspended_at is null from gf_orgs where id={oe}')=='1'); iv=(edu.post('organizacao.pessoa',{'o':oe,'email':X,'role':'membro'},OG(oe)),sql(f'select id from gf_invites where org_id={oe}'))[1]
ana.post('administracao.suspender',{'o':oe,'current':PW[A]},OG(oe)); ok('organização suspensa','Organização suspensa' in ana.t and 'suspensa' in ana.get(AD).t)
ok('suspensa: ninguém abre nem altera',{cl.req('GET',p_).st for cl in(edu,lia) for p_ in(f'index.php?r=mes&e={se}',f'index.php?r=relatorios&e={se}')}|{edu.req('GET',OG(oe)).st,edu.req('GET',AU(oe)).st,edu.req('POST','index.php?r=lancamento.criar',{'_csrf':edu.csrf('index.php?r=seguranca'),'e':se}).st,edu.req('POST','index.php?r=espaco.criar',{'_csrf':edu.csrf('index.php?r=seguranca'),'o':oe,'name':'z','kind':'casa'}).st}=={403})
edu.get(f'index.php?r=inicio&o={oe}'); ok('suspensa: a pessoa é avisada','está suspensa' in edu.t and 'Obra' not in edu.t); ok('suspensa: as outras organizações seguem',edu.req('GET','index.php?r=mes&e=1').st==200); ok('suspensa: convite não vale','Serra' not in xav.get('index.php?r=inicio').t and xav.req('POST','index.php?r=convite.aceitar',{'_csrf':xav.csrf('index.php?r=seguranca'),'id':iv}).st==404)
sh(PHP,'sh','-c',f'rm -f {ROOT}app/storage/backups/espaco-{se}-*'); sql(f"delete from gf_backups where workspace_id={se}; update gf_workspaces set backup_every='dia',backup_at=null,backup_tried_at=null where id={se}; update gf_orgs set seal_mail=1,seal_at=null where id={oe}"); MAIL.clear(); C().req('GET',CR); time.sleep(.5); ok('suspensa: sem backup automático nem selo por e-mail',sql(f'select count(*) from gf_backups where workspace_id={se}')=='0' and not MAIL); sql(f"update gf_orgs set seal_mail=0; update gf_workspaces set backup_every='nao' where id={se}")
ana.post('administracao.suspender',{'o':oe,'reativar':1,'current':PW[A]},OG(oe)); ok('reativada: volta tudo','Organização reativada' in ana.t and lia.req('GET',f'index.php?r=mes&e={se}').st==200 and chain(oe),(why(oe),lia.st))
# ---------- excluir e restaurar a organização
unlock(); edu.post('espaco.criar',{'o':oe,'name':'Cofre','kind':'casa'},f'index.php?r=inicio&o={oe}'); sc=sql(f'select max(id) from gf_workspaces where org_id={oe}')
edu.post('backup.senha',{'e':sc,'secret':'segredo do cofre 1','secret2':'segredo do cofre 1','current':PW[E]},f'index.php?r=backup&e={sc}'); ok('espaço com senha nos backups',sql(f'select backup_public is not null from gf_workspaces where id={sc}')=='1',c1(edu.t)[:400])
EXC=f'index.php?r=administracao.excluir&o={oe}'; no=sql(f'select name from gf_orgs where id={oe}'); FO=f'confirmo que quero excluir a organização {no}'; snap=lambda:sql(f"select id,org_id,name,kind,backup_every from gf_workspaces where org_id={oe} and id<>{sc}; select description,amount_cents,date,paid from gf_entries where workspace_id={se} order by 1,2; select user_id,role from gf_members where workspace_id={se} order by 1; select user_id,admin from gf_org_members where org_id={oe} order by 1"); antes_=snap()
tot=lambda:sql(f'select count(*) from gf_workspaces where org_id={oe}')
ana.get(EXC); ok('tela de exclusão diz o tamanho, sem nomes de espaços','Espaços: 2' in c1(ana.t) and 'Obra' not in ana.t and FO in html.unescape(ana.t),c1(ana.t)[:500])
ana.post('administracao.excluir-enviar',{'o':oe,'current':'errada','phrase':FO},EXC); a_=tot(); ana.post('administracao.excluir-enviar',{'o':oe,'current':PW[A],'phrase':'sim'},EXC); ok('excluir exige senha e frase',a_=='2'==tot() and ana.st==200)
unlock(); sh(PHP,'sh','-c',f'mv {ROOT}app/storage/backups /tmp/bk; touch {ROOT}app/storage/backups'); ana.post('administracao.excluir-enviar',{'o':oe,'current':PW[A],'phrase':FO},EXC); ok('sem conseguir o backup, nada é apagado','nada foi apagado' in ana.t and snap()==antes_ and tot()=='2' and sql(f'select deleted_at is null from gf_orgs where id={oe}')=='1',c1(ana.t)[:300]); sh(PHP,'sh','-c',f'rm {ROOT}app/storage/backups; mv /tmp/bk {ROOT}app/storage/backups; sed -i /RuntimeException/d {ROOT}app/storage/logs/*.php'); subprocess.run(['docker','restart','-t','0',PHP],capture_output=True)  # o PHP guarda por até 2 minutos que ali havia um arquivo
for _ in range(50):
    try:
        if C().req('GET','index.php?r=entrar').st==200: break
    except OSError: pass
    time.sleep(.2)

unlock(); ana.post('administracao.excluir-enviar',{'o':oe,'current':PW[A],'phrase':FO},EXC); gf_=sql(f'select backup_file from gf_orgs where id={oe}'); gp=ROOT+'app/storage/backups/'+gf_
ok('organização excluída, com backup guardado','excluída' in ana.t and gf_.endswith('.gforg') and sh(PHP,'test','-s',gp).returncode==0 and tot()=='0' and sql(f'select (select count(*) from gf_org_members where org_id={oe})+(select count(*) from gf_invites where org_id={oe})+(select count(*) from gf_deleted_workspaces where org_id={oe})+(select count(*) from gf_entries where workspace_id={se})')=='0',c1(ana.t)[:300])
ok('ninguém mais acessa',{edu.req('GET',f'index.php?r=mes&e={se}').st,edu.req('GET',OG(oe)).st,ana.req('GET',OG(oe)).st,lia.req('GET',f'index.php?r=inicio&o={oe}').st}=={404}); ok('auditoria da excluída continua, conferida e sem dado financeiro',chain(oe) and 'excluída' in ana.t and 'Cimento' not in ana.t and 'Cimento' not in sql(f'select details from gf_audit where org_id={oe} and details is not null'),why(oe))
if KIND=='apache': ok('backup da organização não abre pela web',C().req('GET','app/storage/backups/'+gf_).st in(403,404))
RSO=f'index.php?r=administracao.restaurar&o={oe}'; rest_=lambda:ana.post('administracao.restaurar-enviar',{'o':oe,'current':PW[A],'phrase':'restaurar organização'},RSO)
sh(PHP,'cp','-p',gp,'/tmp/org'); sh(PHP,'sh','-c',f'truncate -s -40 {gp}'); unlock(); rest_(); a_=tot(),'nada mudou' in ana.t; sh(PHP,'cp','-p','/tmp/org',gp); php(f"$s=file_get_contents('{gp}');file_put_contents('{gp}',str_replace('\"admin\":0','\"admin\":1',$s,$k));if(!$k)exit(1);"); rest_(); ok('arquivo cortado ou alterado não restaura nada',a_==('0',True)and tot()=='0' and 'nada mudou' in ana.t and sql(f'select deleted_at is not null from gf_orgs where id={oe}')=='1',(a_,c1(ana.t)[:300])); sh(PHP,'cp','-p','/tmp/org',gp); sh(PHP,'sh','-c',f'sed -i /RuntimeException/d {ROOT}app/storage/logs/*.php')
unlock(); rest_(); ok('organização volta com os mesmos espaços, lançamentos, pessoas e papéis',snap()==antes_ and 'restaurada' in ana.t and 'esperam a senha do backup: 1' in ana.t,(antes_[:200],snap()[:200],c1(ana.t)[:300])); ok('quem administra o sistema não ganhou acesso',ana.req('GET',f'index.php?r=mes&e={se}').st==404 and edu.req('GET',f'index.php?r=mes&e={se}').st==200 and lia.req('GET',f'index.php?r=mes&e={se}').st==200); ok('auditoria confere depois da volta',chain(oe),why(oe)); ok('o arquivo da organização some depois de restaurado',sh(PHP,'test','-e',gp).returncode!=0)
edu.get('index.php?r=restaurar'); dl=sql(f"select id from gf_deleted_workspaces where org_id={oe} and name='Cofre'"); unlock(); edu.get(f'index.php?r=restaurar&id={dl}&e=0'); print('tela',edu.st,dl,c1(edu.t)[:300]) if edu.st!=200 or '_csrf' not in edu.t else None; edu.post('backup.restaurar',{'id':dl,'e':0,'current':PW[E],'phrase':'restaurar backup','secret':'segredo do cofre 1'},f'index.php?r=restaurar&id={dl}&e=0'); ok('espaço com senha volta com a senha',sql(f"select count(*) from gf_workspaces where org_id={oe} and name like 'Cofre%'")=='1',c1(edu.t)[:400])
ok('o último backup de espaço apagado volta junto',sql(f"select count(*) from gf_deleted_workspaces where org_id={oe} and name='Passageiro'")=='1')
unlock(); ana.post('administracao.excluir-enviar',{'o':oe,'current':PW[A],'phrase':FO},EXC); gf_=sql(f'select backup_file from gf_orgs where id={oe}'); DR=f'index.php?r=administracao.descartar&o={oe}'; ana.post('administracao.descartar-enviar',{'o':oe,'current':PW[A],'phrase':'x'},DR); a_=sql(f'select backup_file is not null from gf_orgs where id={oe}'); ana.post('administracao.descartar-enviar',{'o':oe,'current':PW[A],'phrase':f'confirmo que quero excluir o backup da organização {no}'},DR)
ok('excluir o backup da organização pede a frase e é definitivo',a_=='1' and sh(PHP,'test','-e',ROOT+'app/storage/backups/'+gf_).returncode!=0 and ana.req('GET',RSO).st==404 and chain(oe),c1(ana.t)[:300])
ok('nenhum arquivo de backup ficou esquecido na pasta',soltos()<=sl0,soltos()-sl0)
edu.get('index.php?r=inicio'); ok('quem voltou a ter uma só organização entra direto','<h1>Meus espaços</h1>' in edu.t)
# ---------- revisão de segurança da 0.14.0
unlock(); ana.post('espaco.criar',{'o':1,'name':'Revisão','kind':'casa'},'index.php?r=inicio&o=1'); zw=sql("select id from gf_workspaces where name='Revisão'"); ZB=f'index.php?r=backup&e={zw}'; zv=lambda t_,i_:sql(f'select version from {t_} where id={i_}')
Z=lambda r_,f,page=None:envia(ana,r_,f,zw,page); zconta=lambda nome,ini='2026-01-01':(Z('conta.salvar',{'name':nome,'kind':'corrente','opening':'0','opening_date':ini}),sql(f"select id from gf_accounts where workspace_id={zw} and name='{nome}'"))[1]
zc=zconta('Conta Z'); zl=lambda d_,data,v_='50,00',c_=None:(Z('lancamento.criar',{'type':'despesa','description':d_,'amount':v_,'date':data,'where':'c'+(c_ or zc),'category':cat('Diversos',zw),'paid':'1'}),sql(f"select max(id) from gf_entries where workspace_id={zw} and description='{d_}'"))[1]
zl('Base Z','2026-01-05')
# senha e frequência dos backups na restauração
zk=lambda w_:sql(f'select coalesce(md5(backup_public),0),coalesce(md5(backup_private),0),backup_every from gf_workspaces where id={w_}'); zbk=lambda:sql(f'select max(id) from gf_backups where workspace_id={zw}'); znovo=lambda:sql('select max(id) from gf_workspaces')
def zrest(i_,sec=''): unlock(); n_=znovo(); g_=f'index.php?r=restaurar&e={zw}&id={i_}'; ana.post('backup.restaurar',{'e':zw,'id':i_,'current':PW[A],'phrase':'restaurar backup','secret':sec},g_); m_=znovo(); return m_ if m_!=n_ else None
ZS='cofre azul do sítio'; sql(f"update gf_workspaces set backup_every='mes' where id={zw}"); unlock(); ana.post('administracao.backup-agora',{},AD); za=zbk()
zr=zrest(za); ok('espaço sem senha restaurado continua sem senha, com a mesma frequência',zr and zk(zr)=='0\t0\tmes',zr and zk(zr))
ana.post('backup.senha',{'e':zw,'secret':ZS,'secret2':ZS,'current':PW[A]},ZB); zk0=zk(zw); ok('espaço de teste com senha',zk0.split('\t')[0]!='0'); zr=zrest(za); ok('backup aberto do servidor: o espaço novo segue a senha atual do original',zr and zk(zr)==zk0 and 'continuam com senha' in ana.t,(zr and zk(zr),zk0))
unlock(); ana.post('administracao.backup-agora',{},AD); zf=zbk(); ok('backup novo sai com senha',sql(f'select locked from gf_backups where id={zf}')=='1'); ana.post('backup.senha',{'e':zw,'tirar':1,'current':PW[A]},ZB); zr=zrest(zf,ZS); ok('backup com senha: o espaço novo mantém a mesma senha',zr and zk(zr)==zk0,(zr and zk(zr),zk0))
unlock(); ana.post('administracao.backup-agora',{},AD); zx=sql(f'select file from gf_backups where workspace_id={zr} order by id desc limit 1'); ok('os automáticos do espaço restaurado saem fechados',sh(PHP,'sh','-c',f'head -c 40 {ROOT}app/storage/backups/{zx}').stdout.split('\n')[0].endswith('chave')); zq=sql(f'select max(id) from gf_backups where workspace_id={zr}'); unlock(); n_=znovo(); ana.post('backup.restaurar',{'e':zr,'id':zq,'current':PW[A],'phrase':'restaurar backup','secret':ZS},f'index.php?r=restaurar&e={zr}&id={zq}'); ok('e abrem com ela',znovo()!=n_)
zman=lambda **x:raw(ana,'backup.baixar',{'e':zw,'current':PW[A],'_csrf':ana.csrf(ZB),**x})[2]; unlock(); m_=rest(ana,zman(secret=ZS,secret2=ZS),ZS); ok('arquivo enviado com senha protege os automáticos do espaço novo',m_ and zk(m_.group(1)).split('\t')[0]!='0'); m_=rest(ana,zman(),''); ok('arquivo enviado sem senha fica sem',m_ and zk(m_.group(1)).startswith('0\t0'))
# o arquivo não escolhe uma chave do servidor
php(f"$k=openssl_pkey_new(['private_key_bits'=>2048]);openssl_pkey_export($k,$p);file_put_contents('/tmp/alheia.key',$p);chmod('/tmp/alheia.key',0644);$m='GERENCIADOR-FINANCEIRO-BACKUP 1 ';$b=substr(base64_decode('{base64.b64encode(zman()).decode()}'),strlen($m.\"aberto\\n\"));$u=openssl_pkey_get_details($k)['key'];foreach(['f'=>'file:///tmp/alheia.key','t'=>$p] as $n=>$x)file_put_contents('/tmp/forjado-'.$n,base64_encode($m.\"chave\\n\".Gf\\BackupKey::seal($b,$u,base64_encode(Gf\\BackupKey::encrypt($x,'senha do arquivo','gf-chave-de-backup')))));")
zj=lambda k_:base64.b64decode(sh(PHP,'cat','/tmp/forjado-'+k_).stdout); unlock(); ok('backup que aponta para uma chave do servidor é recusado',rest(ana,zj('f'),'senha do arquivo') is None and 'senha do backup está incorreta' in ana.t,c1(ana.t)[:300]); ok('o mesmo arquivo com a chave em texto abre',rest(ana,zj('t'),'senha do arquivo')); sh(PHP,'sh','-c','rm -f /tmp/alheia.key /tmp/forjado-*')
# guardar menos backups
unlock(); ana.post('administracao.backups',{'guardar':'5','current':PW[A]},AD); [ana.post('administracao.backup-agora',{},AD) for _ in range(2)]; zn=lambda:sql('select count(*) from gf_backups'); n0=zn(); zg=lambda:sql("select v from gf_settings where k='backups_guardados'")
ana.post('administracao.backups',{'guardar':'1'},AD); zm=re.search(r'apagados agora: (\d+)',ana.t); ok('guardar menos pede a senha e diz quantos somem','name="current"' in ana.t and zg()=='5' and zn()==n0 and zm and int(zm.group(1))>0,c1(ana.t)[:300]); ana.post('administracao.backups',{'guardar':'1','current':'errada'},AD); ok('senha errada não apaga backup',zg()=='5' and zn()==n0)
ana.post('administracao.backups',{'guardar':'1','current':PW[A]},AD); ok('com a senha, apaga o que a tela disse e registra na auditoria',zg()=='1' and int(n0)-int(zn())==int(zm.group(1)) and sql("select details from gf_audit where action='sistema.backups_guardados' order by id desc limit 1")=='5 → 1',(n0,zn(),zm.group(1))); ana.post('administracao.backups',{'guardar':'3'},AD); ok('guardar mais não pede senha',zg()=='3' and sql("select details from gf_audit where action='sistema.backups_guardados' order by id desc limit 1")=='1 → 3')
# sem auditoria, nada é gravado
unlock(); zp=zl('Pendente Z','2099-01-10'); Z('investimento.salvar',{'name':'CDB Z','kind':'renda_fixa','owner':''}); zi=sql(f"select id from gf_investments where workspace_id={zw}"); Z('emprestimo.criar',{'direction':'fornecido','name':'Joel Z','amount':'1000,00','date':'2026-03-01','from':zc}); ze=sql(f'select id from gf_loans where workspace_id={zw}'); xav.post('espaco.convidar',{},'index.php?r=seguranca'); Z('espaco.convidar',{'id':zw,'email':'futuro@exemplo.test','role':'leitor'},f'index.php?r=espaco&id={zw}'); zh=sql(f'select id from gf_invites where workspace_id={zw}')
zs=lambda:sql(f"select paid,version from gf_entries where id={zp}; select count(*) from gf_investment_values where investment_id={zi}; select note,version from gf_loans where id={ze}; select name,version from gf_investments where id={zi}; select count(*),max(token_hash) from gf_invites where workspace_id={zw}; select v from gf_settings where k='sessao_horas'; select count(*) from gf_workspaces where id={zw} and backup_public is not null; select count(*) from gf_sessions where user_id={uid[L]}"); z0=zs(); zt=ana.csrf(AD)
sql('rename table gf_audit_heads to gf_audit_heads_z')
try: zst={r_:ana.req('POST','index.php?r='+r_,{**f_,'_csrf':zt}).st for r_,f_ in {'lancamento.pagar':{'e':zw,'id':zp,'version':1},'investimento.valor':{'e':zw,'id':zi,'amount':'10','date':'2026-02-01'},'emprestimo.salvar':{'e':zw,'id':ze,'version':1,'name':'Outro','note':'x'},'investimento.salvar':{'e':zw,'id':zi,'version':1,'name':'Outro','kind':'outro'},'espaco.cancelar-convite':{'id':zw,'invite':zh},'administracao.sessao':{'tempo':'3','unidade':'horas'},'administracao.encerrar':{'user':uid[L]},'backup.senha':{'e':zw,'secret':ZS,'secret2':ZS,'current':PW[A]}}.items()}
finally: sql('rename table gf_audit_heads_z to gf_audit_heads')
ok('sem conseguir registrar na auditoria, a mudança não fica',set(zst.values())=={500} and zs()==z0,(zst,z0,zs())); sh(PHP,'sh','-c',f'sed -i /gf_audit_heads/d {ROOT}app/storage/logs/*.php'); Z('lancamento.pagar',{'id':zp,'version':1}); ok('e volta a funcionar com ela',sql(f'select paid from gf_entries where id={zp}')=='1')
# custo dos investimentos no IRPF
def zinv(nome,*passos):
    Z('investimento.salvar',{'name':nome,'kind':'renda_fixa','owner':''}); i_=sql(f"select id from gf_investments where workspace_id={zw} and name='{nome}'")
    for k_,v_,d_ in passos: Z('investimento.valor' if k_=='valor' else 'investimento.movimento',{'id':i_,'amount':v_,'date':d_,'from':'',**({} if k_=='valor' else {'move':k_})},f'index.php?r=investimento&e={zw}&id={i_}')
    return i_
unlock(); zinv('Com valor',('aplicacao','1000','2025-02-10'),('valor','2000','2026-01-15'),('resgate','1200','2026-01-20')); zinv('Sem valor',('aplicacao','1000','2025-02-10'),('resgate','300','2026-01-20')); zinv('No dia',('aplicacao','1000','2025-02-10'),('valor','800','2026-01-20'),('resgate','1200','2026-01-20')); zinv('Tudo',('aplicacao','1000','2025-02-10'),('valor','1500','2026-01-10'),('resgate','1500','2026-01-20')); zinv('Queda',('aplicacao','1000','2025-02-10'),('valor','500','2026-01-10'),('resgate','250','2026-01-20')); zinv('Passou',('aplicacao','1000','2025-02-10'),('resgate','1400','2026-01-20'),('aplicacao','100','2026-01-21'))
ana.get(f'index.php?r=irpf&e={zw}&ano=2026'); zt_=c1(ana.t); zu={nome:(re.search(rf'Investimento {nome} (R\$ [\d.,-]+ R\$ [\d.,-]+)',zt_) or [0,None])[1] for nome in('Com valor','Sem valor','No dia','Tudo','Queda','Passou')}
ok('IRPF: o resgate leva só a parte proporcional do custo, e ele nunca fica negativo',zu=={'Com valor':'R$ 1.000,00 R$ 400,00','Sem valor':'R$ 1.000,00 R$ 700,00','No dia':'R$ 1.000,00 R$ 400,00','Tudo':'R$ 1.000,00 R$ 0,00','Queda':'R$ 1.000,00 R$ 500,00','Passou':'R$ 1.000,00 R$ 100,00'},zu); ana.get(f'index.php?r=irpf.pdf&e={zw}&ano=2026'); ok('PDF do IRPF com investimentos',ana.t.startswith('%PDF'))
# empréstimo não fica negativo
unlock(); zo=f'index.php?r=emprestimo&e={zw}&id={ze}'; zpe=lambda v_,**x:Z('emprestimo.movimento',{'id':ze,'move':'pagamento','amount':v_,'date':'2026-04-01','from':zc,**x},zo); zpe('400,00'); zpe('200,00',move='mais'); z1,z2=sql(f"select id from gf_entries where loan_id={ze} and type='emp_sai' order by id").split(); z3=sql(f"select id from gf_entries where loan_id={ze} and type='emp_entra'"); zd=lambda i_:(Z('lancamento.excluir',{'id':i_,'version':zv('gf_entries',i_)},zo),sql(f'select deleted_at is not null from gf_entries where id={i_}'))[1]
ok('o valor emprestado não sai antes dos pagamentos',zd(z1)=='0' and 'Exclua antes os pagamentos' in ana.t and zd(z2)=='1',c1(ana.t)[:300]); ok('sem os pagamentos, sai',zd(z3)=='1' and zd(z1)=='1')
# desfazer confere a conta
unlock(); zy=zconta('Conta Y'); z5=zl('Volta Z','2026-02-01',c_=zy); zdel=lambda:Z('lancamento.excluir',{'id':z5,'version':zv('gf_entries',z5)}); zback=lambda:(Z('lancamento.restaurar',{'id':z5}),sql(f'select deleted_at is null from gf_entries where id={z5}'))[1]; zini=lambda d_:Z('conta.salvar',{'id':zy,'version':zv('gf_accounts',zy),'name':'Conta Y','kind':'corrente','opening':'0','opening_date':d_}); zarq=lambda:Z('cadastro.arquivar',{'what':'conta','id':zy,'version':zv('gf_accounts',zy),'toggle':1})
zdel(); zini('2026-06-01'); ok('desfazer recusa lançamento de antes do início da conta',zback()=='0' and 'agora começa em 01/06/2026' in ana.t,c1(ana.t)[:300]); zini('2026-01-01'); zarq(); ok('desfazer recusa conta arquivada',zback()=='0' and 'Reative antes Conta Y' in ana.t); zarq(); ok('com a conta certa, desfaz',zback()=='1')
# endereço atrás de proxy e limites por rede
r=json.loads(php("Gf\\Config::get('x');$c=Gf\\Config::get('proxy');$o=[];foreach([['1.2.3.4','9.9.9.9',[]],['10.0.0.5','9.9.9.9',['10.0.0.0/8']],['10.0.0.5','6.6.6.6, 9.9.9.9, 10.1.1.1',['10.0.0.0/8']],['10.0.0.5','lixo',['10.0.0.5']],['8.8.8.8','9.9.9.9',['10.0.0.0/8']],['::ffff:10.0.0.5','2001:db8::1',['10.0.0.5']],['2001:db8:1::5','9.9.9.9',['2001:db8:1::/48']],['10.0.0.5','9.9.9.9',['10.0.0.0/33','x','/8','10.0.0.0/x']],['172.20.1.1','9.9.9.9',['172.16.0.0/12']],['172.32.1.1','9.9.9.9',['172.16.0.0/12']]] as [$a,$x,$p]){$_SERVER['REMOTE_ADDR']=$a;$_SERVER['HTTP_X_FORWARDED_FOR']=$x;Gf\\Config::use(['proxy'=>$p]);$o[]=Gf\\Request::ip();}foreach(['2001:db8:1:2:3:4:5:6'=>[64,48],'1.2.3.4'=>[64]] as $a=>$b)foreach($b as $n){$_SERVER['REMOTE_ADDR']=$a;Gf\\Config::use([]);$o[]=Gf\\Request::network($n);}echo json_encode($o,JSON_UNESCAPED_SLASHES);"))
ok('X-Forwarded-For só vale vindo do proxy configurado, lido do fim',r[:10]==['1.2.3.4','9.9.9.9','9.9.9.9','10.0.0.5','8.8.8.8','2001:db8::1','9.9.9.9','10.0.0.5','9.9.9.9','172.32.1.1'],r); ok('limites de IPv6 contam a rede inteira',r[10:]==['2001:db8:1:2::/64','2001:db8:1::/48','1.2.3.4'],r[10:])
unlock(); z=C(); z.get('index.php?r=entrar'); zc_=z.csrf(); ok('cabeçalho de proxy inventado não escapa do limite',[z.req('POST','index.php?r=entrar.enviar',{'email':X,'password':'errada','_csrf':zc_},{'X-Forwarded-For':f'9.9.9.{i_}'}).st for i_ in range(6)]==[303]*5+[429])
# pasta aberta
ana.get(AD); ok('administração confere se a pasta app está fechada','data-aberta="app/certs/digicert-trusted-root-g4.pem" hidden' in ana.t); z=C().req('GET','app/certs/digicert-trusted-root-g4.pem'); ok('o certificado só abre onde o .htaccess não vale',(z.st==403)==(KIND=='apache'),z.st)
# troca de e-mail
unlock(); X2='xavier.novo@exemplo.test'; fresh(X); MAIL.clear(); zsg='index.php?r=seguranca'; zem=lambda cl,novo,**x:(unlock(),fresh(X),sql(f'update gf_users set totp_last_step=0 where id={uid[X]}'),cl.post('seguranca.email',{'email':novo,'current':PW[X],'code':totp(SEC[X]),**x},zsg))[3]; zmail=lambda:sql(f'select email from gf_users where id={uid[X]}'); zoutro=full(X)
zem(xav,X2,current='errada'); ok('trocar e-mail exige a senha','atual está incorreta' in xav.t and not MAIL); zem(xav,X2,code='000000'); ok('trocar e-mail exige o código','Código incorreto' in xav.t and not MAIL); zem(xav,X); ok('recusa o mesmo e-mail','já é o e-mail' in xav.t and not MAIL)
zem(xav,A); za_=re.findall('role="status">([^<]+)',xav.t); ok('e-mail de outra conta: só o dono é avisado, sem link',len(MAIL)==1 and 'já tem uma' in mailtext() and 't=' not in mailtext() and sql('select count(*) from gf_email_changes')=='0'); MAIL.clear()
zem(xav,X2); ok('a resposta não revela se o e-mail tem conta',[x_.replace(X2,'@') for x_ in re.findall('role="status">([^<]+)',xav.t)]==[x_.replace(A,'@') for x_ in za_]!=[]); ztk=re.search(r't=([\w-]{43})',mailtext()).group(1); zlk='index.php?r=seguranca.email-confirmar&t='+ztk; ok('o e-mail só muda com a confirmação',zmail()==X and ztk not in sql('select * from gf_email_changes') and f'To: {X2}' in MAIL[-1])
ok('o link não vale em outra conta nem sem login',ana.req('GET',zlk).st==404 and C().req('GET',zlk).st==303 and ana.req('POST','index.php?r=seguranca.email-trocar',{'t':ztk,'_csrf':ana.csrf(AD)}).st==404 and zmail()==X); ana.get(AD)
MAIL.clear(); xav.get(zlk); ok('tela mostra os dois endereços',X in xav.t and X2 in xav.t); xav.post('seguranca.email-trocar',{'t':ztk}); ok('troca o e-mail, avisa o antigo e encerra os outros acessos','E-mail trocado' in xav.t and zmail()==X2 and len(MAIL)==1 and f'To: {X}' in MAIL[0] and 'name="password"' in zoutro.get('index.php?r=inicio').t,c1(xav.t)[:300]); ok('link de troca vale uma vez',xav.req('GET',zlk).st==404)
unlock(); ok('o login passa a ser pelo novo','entrar.enviar' in login1(X).t and 'codigo.enviar' in login1(X2,PW[X]).t)
# exclusão de usuário
unlock(); xav.get(zsg); ZU=f'index.php?r=administracao.usuario&o={uid[X]}'; ok('só quem administra o sistema exclui usuário',xav.req('GET',ZU).st==404 and xav.req('POST','index.php?r=administracao.usuario-excluir',{'o':uid[E],'_csrf':xav.csrf(zsg)}).st==404); ok('o administrador do sistema não pode ser excluído',ana.req('GET',f'index.php?r=administracao.usuario&o={uid[A]}').st==404)
ZF='confirmo que quero excluir o usuário Xavier Luz'; zdu=lambda **x:(unlock(),ana.post('administracao.usuario-excluir',{'o':uid[X],'current':PW[A],'phrase':ZF,**x},ZU))[1]; zvive=lambda:sql(f'select count(*) from gf_users where id={uid[X]}')
ana.post('organizacao.pessoa',{'o':1,'email':X2,'role':'membro'},'index.php?r=organizacao&o=1'); sql(f"insert into gf_members values({zw},{uid[X]},'editor',utc_timestamp()); update gf_entries set person_id={uid[X]},updated_by={uid[X]} where id={z5}"); ana.post('organizacao.criar',{'name':'Só do Xavier','email':X2,'current':PW[A]},AD); zox=sql("select id from gf_orgs where name='Só do Xavier'")
for o_ in sql(f'select org_id from gf_org_members where user_id={uid[X]} and admin=1 and org_id<>{zox}').split(): unlock(); ana.post('organizacao.pessoa',{'o':o_,'email':A,'role':'admin','current':PW[A]},OG(o_))
zdu(phrase='sim'); zdu(current='errada'); ok('excluir usuário exige senha e frase',zvive()=='1'); zdu(); ok('quem é o único administrador de uma organização não sai',zvive()=='1' and 'única pessoa que administra a organização Só do Xavier' in ana.t and sql(f'select count(*) from gf_members where user_id={uid[X]}')!='0',c1(ana.t)[:300])
unlock(); ana.post('organizacao.pessoa',{'o':zox,'email':A,'role':'admin','current':PW[A]},OG(zox)); zdu(); ok('usuário excluído sai de tudo e não entra mais',zvive()=='0' and 'excluído' in ana.t and sql(f"select (select count(*) from gf_org_members where user_id={uid[X]})+(select count(*) from gf_members where user_id={uid[X]})+(select count(*) from gf_sessions where user_id={uid[X]})+(select count(*) from gf_invites where email='{X2}')")=='0' and 'name="password"' in xav.get('index.php?r=inicio').t and 'incorretos' in login1(X2,PW[X]).t,c1(ana.t)[:300])
ok('os lançamentos ficam, sem responsável',sql(f'select person_id is null,deleted_at is null from gf_entries where id={z5}')=='1\t1' and ana.req('GET',f'index.php?r=lancamento&e={zw}&id={z5}').st==200); ok('a auditoria continua conferindo',chain(0) and chain(1) and chain(zox) and sql("select count(*) from gf_audit where action='sistema.usuario_excluido' and org_id=0")=='1',(why(0),why(1)))
# a volta de uma organização reconhece quem trocou de e-mail
unlock(); ana.post('organizacao.pessoa',{'o':zox,'email':E,'role':'membro'},OG(zox)); ana.post('administracao.excluir-enviar',{'o':zox,'current':PW[A],'phrase':'confirmo que quero excluir a organização Só do Xavier'},f'index.php?r=administracao.excluir&o={zox}'); sql(f"update gf_users set email='edu.novo@exemplo.test' where id={uid[E]}"); ana.post('administracao.restaurar-enviar',{'o':zox,'current':PW[A],'phrase':'restaurar organização'},f'index.php?r=administracao.restaurar&o={zox}'); ok('organização restaurada traz de volta quem trocou de e-mail',sql(f'select group_concat(user_id order by user_id) from gf_org_members where org_id={zox}')==','.join(sorted([str(uid[A]),str(uid[E])],key=int)),c1(ana.t)[:300]); sql(f"update gf_users set email='{E}' where id={uid[E]}")
# ---------- correções da 0.14.1
# e-mail parecido não recebe o link nem gasta o limite de outro jeito
unlock(); MAIL.clear()
for em_ in('lia@éxemplo.test','lía@exemplo.test','lia@exemplo.te\u00adst'): C().post('esqueci.enviar',{'email':em_},'index.php?r=esqueci')
time.sleep(4); ok('endereço parecido não recebe o link de redefinir a senha',not MAIL and sql(f'select count(*) from gf_password_resets where user_id={uid[L]}')=='0',MAIL)
unlock(); sa_=sql(f"select count(*) from gf_audit where action='login.senha_errada' and user_id={uid[L]}"); [login1(em_,'errada errada') for em_ in('lía@exemplo.test','lìa@exemplo.test')]; ok('variação do e-mail não testa a senha da conta',sql(f"select count(*) from gf_audit where action='login.senha_errada' and user_id={uid[L]}")==sa_ and 'incorretos' in login1('lía@exemplo.test',PW[L]).t)
ok('o banco compara e-mails letra por letra',sql("select collation_name from information_schema.columns where table_schema='gf' and table_name='gf_users' and column_name='email'")=='utf8mb4_bin')
# a renovação da sessão tem limite
unlock(); cs_=full(L); hs_=hashlib.sha256(cs_.ck['gf_sessao'].encode()).hexdigest(); ps_=lambda h_:(sql(f"update gf_sessions set created_at=utc_timestamp()-interval {h_} hour,expires_at=utc_timestamp()+interval 300 second where id_hash='{hs_}'"),cs_.get('index.php?r=seguranca'),cs_.post('sessao.renovar',{},follow=False),json.loads(cs_.t))[3]
hp_=int(sql("select coalesce((select v from gf_settings where k='sessao_horas'),8)")); r1_,r2_,r3_=ps_(1),ps_(hp_+23),ps_(hp_+24)
ok('a renovação soma no máximo 24 horas',7480<=r1_['resta']<=7500 and r1_['renova'] and 3500<=r2_['resta']<=3600 and not r2_['renova'] and 290<=r3_['resta']<=300 and not r3_['renova'],(r1_,r2_,r3_)); ok('a página avisa que não dá mais para renovar','data-ultima' in cs_.get('index.php?r=seguranca').t and 'data-ultima' not in ana.get(AD).t)
# proxy configurado vale também para o HTTPS
r=json.loads(php("Gf\\Config::get('x');$o=[];foreach([['1.2.3.4',[]],['1.2.3.4',['10.0.0.0/8']],['10.0.0.5',['10.0.0.0/8']]] as [$a,$p]){$_SERVER['REMOTE_ADDR']=$a;$_SERVER['HTTP_X_FORWARDED_PROTO']='https';$_SERVER['SERVER_PORT']='80';unset($_SERVER['HTTPS']);Gf\\Config::use(['proxy'=>$p]);$o[]=Gf\\Request::https();}echo json_encode($o);")); ok('com proxy configurado, o aviso de HTTPS só vale vindo dele',r==[True,False,True],r)
# envio maior que o PHP aceita
q_=http.client.HTTPConnection('127.0.0.1',PORT,timeout=60); q_.request('POST',B+'index.php?r=backup.restaurar',b'--xx\r\nContent-Disposition: form-data; name="a"\r\n\r\n'+b'x'*9_000_000+b'\r\n--xx--\r\n',{'Host':'exemplo.test','X-Forwarded-Proto':'https','Cookie':'; '.join(f'{k}={v}' for k,v in ana.ck.items()),'Content-Type':'multipart/form-data; boundary=xx'}); r_=q_.getresponse(); t_=r_.read().decode('utf8','replace'); ok('envio grande demais diz o motivo','post_max_size' in t_ and 'expirou' not in t_,(r_.status,t_[:300]))
# regras de data e de cartão
unlock(); zf=dia(20); Z('conta.salvar',{'name':'Conta F','kind':'corrente','opening':'0','opening_date':zf}); zfc=sql(f"select id from gf_accounts where workspace_id={zw} and name='Conta F'"); z6=zl('Pendente F',dia(25),c_=zfc); Z('lancamento.pagar',{'id':z6,'version':zv('gf_entries',z6)}); ok('marcar como pago respeita o início da conta',sql(f'select paid from gf_entries where id={z6}')=='0' and 'só começa em' in ana.t,c1(ana.t)[:300])
Z('cartao.salvar',{'name':'Cartão Z','closing_day':'5','due_day':'15','limit':''}); zk1=sql(f"select id from gf_cards where workspace_id={zw} and name='Cartão Z'"); zsa=sql(f"select id from gf_categories where workspace_id={zw} and name='Saúde'")
zbuy=lambda d_,v_,m_:(Z('lancamento.criar',{'type':'despesa','description':d_,'amount':v_,'date':m_+'-01','where':'k'+zk1,'category':zsa,'invoice':m_}),sql(f"select max(id) from gf_entries where workspace_id={zw} and description='{d_}'"))[1]
z7=zbuy('Dentista Z','300','2025-08'); zir=lambda:(ana.get(f'index.php?r=irpf&e={zw}&ano=2025'),c1(ana.t))[1]; t1_=zir(); ok('IRPF deixa fora a fatura em aberto e avisa','Dentista Z' not in t1_ and 'com valor em aberto: R$ 300,00' in t1_,t1_[:600])
zcb=zconta('Conta B','2025-01-01'); zpay=lambda v_:Z('fatura.pagar',{'cartao':zk1,'mes':'2025-08','from':zcb,'amount':v_,'date':'2025-08-15'}); zpay('100'); t2_=zir(); zpay('200'); t3_=zir(); ok('IRPF conta a compra depois da fatura paga por inteiro',sql(f"select sum(amount_cents) from gf_entries where card_id={zk1} and type='fatura'")=='30000' and 'com valor em aberto: R$ 300,00' in t2_ and 'Dentista Z 1 R$ 300,00' in t3_ and 'com valor em aberto' not in t3_,(re.findall(r'(?:cartão com valor|Dentista Z).{0,40}',t2_),re.findall(r'(?:cartão com valor|Dentista Z).{0,40}',t3_),c1(ana.t)[:200])); ana.get(f'index.php?r=irpf.pdf&e={zw}&ano=2025'); ok('PDF do IRPF com cartão',ana.t.startswith('%PDF'))
z8=zbuy('Solta Z','10','2025-09'); Z('lancamento.excluir',{'id':z8,'version':zv('gf_entries',z8)}); zca=lambda:Z('cadastro.arquivar',{'what':'cartao','id':zk1,'version':zv('gf_cards',zk1),'toggle':1}); zca(); Z('lancamento.restaurar',{'id':z8}); ok('desfazer recusa cartão arquivado',sql(f'select deleted_at is not null from gf_entries where id={z8}')=='1' and 'Reative antes Cartão Z' in ana.t,c1(ana.t)[:300]); zca(); Z('lancamento.restaurar',{'id':z8}); ok('com o cartão reativado, desfaz',sql(f'select deleted_at is null from gf_entries where id={z8}')=='1')
ym_=f'{HOJE.year-1}-01'; Z('fixa.salvar',{'type':'despesa','description':'Plano Z','amount':'50','where':'k'+zk1,'category':zsa,'day':'1','start':ym_}); n_=sql(f"select count(*) from gf_entries where workspace_id={zw} and description='Plano Z'"); ana.get(f'index.php?r=irpf&e={zw}&ano={HOJE.year-1}'); ok('IRPF aberto direto cria as contas fixas do ano',n_=='0' and int(sql(f"select count(*) from gf_entries where workspace_id={zw} and description='Plano Z'"))==12,n_)
Z('emprestimo.criar',{'direction':'fornecido','name':'Datas','amount':'1000','date':'2025-06-01','from':'','note':''}); zd_=sql(f"select id from gf_loans where workspace_id={zw} and name='Datas'"); zm_=lambda v_,d_:(Z('emprestimo.movimento',{'id':zd_,'move':'pagamento','amount':v_,'date':d_,'from':''},f'index.php?r=emprestimo&e={zw}&id={zd_}'),sql(f"select count(*) from gf_entries where loan_id={zd_} and deleted_at is null"))[1]
ok('pagamento não vem antes do empréstimo',zm_('400','2025-05-31')=='1' and 'o que dava para pagar' in ana.t and zm_('400','2025-06-01')=='2' and zm_('700','2025-07-01')=='2' and zm_('600','2025-07-01')=='3',c1(ana.t)[:300])
# ---------- correções da 0.14.2
unlock(); zcx=sql(f"select count(*) from gf_entries where workspace_id={zw}"); Z('lancamento.criar',{'type':'despesa','description':'Ano errado','amount':'200','date':dia(0),'where':'k'+zk1,'category':zsa,'invoice':'2099-12','parts':'2'}); ok('parcela não cai depois de 2099',sql(f"select count(*) from gf_entries where workspace_id={zw}")==zcx and 'janeiro de 2100' in ana.t,c1(ana.t)[:300])
Z('espaco.criar',{'name':'Século','kind':'casa','o':1},'index.php?r=inicio&o=1'); sc_=sql("select id from gf_workspaces where name='Século'"); envia(ana,'conta.salvar',{'name':'C','kind':'corrente','opening':'0','opening_date':'2026-01-01'},sc_); envia(ana,'cartao.salvar',{'name':'K','closing_day':'5','due_day':'15','limit':''},sc_); sk_=sql(f'select id from gf_cards where workspace_id={sc_}'); anota(ana,'despesa','Parcela antiga','10','2026-12-01','k'+sk_,cat('Saúde',sc_),sc_); sql(f"update gf_entries set invoice_month='2100-01-01' where workspace_id={sc_}")
SAP=lambda:(unlock(),ana.post('espaco.apagar-enviar',{'id':sc_,'current':PW[A],'phrase':'confirmo que quero apagar o espaço Século'},f'index.php?r=espaco.apagar&id={sc_}'),sql(f'select count(*) from gf_workspaces where id={sc_}'))[2]; snp_=lambda:sql(f"select (select count(*) from gf_workspaces),(select count(*) from gf_entries),(select count(*) from gf_deleted_workspaces),(select group_concat(org_id,':',seq order by org_id) from gf_audit_heads)")
sql(f"update gf_entries set date='1999-01-01' where workspace_id={sc_}"); ns_=snp_(); nb_0=sh(PHP,'sh','-c',f'ls {ROOT}app/storage/backups | wc -l').stdout; r1_=SAP(); ok('espaço cujo backup não restaura não é apagado, e nada sobra do teste',r1_=='1' and 'não passou no teste de restauração' in ana.t and snp_()==ns_ and sh(PHP,'sh','-c',f'ls {ROOT}app/storage/backups | wc -l').stdout==nb_0,(r1_,ns_,snp_(),c1(ana.t)[:300]))
sql(f"update gf_entries set date='2026-12-01' where workspace_id={sc_}"); r1_=SAP(); sd_=sql("select max(id) from gf_deleted_workspaces"); ng0=znovo(); unlock(); ana.post('backup.restaurar',{'e':0,'id':sd_,'current':PW[A],'phrase':'restaurar backup'},f'index.php?r=restaurar&e=0&id={sd_}'); ok('espaço com parcela em 2100 é apagado e volta',r1_=='0' and znovo()!=ng0 and sql(f'select invoice_month from gf_entries where workspace_id={znovo()}')=='2100-01-01' and chain(1),c1(ana.t)[:300])
zfx=sql(f"select id from gf_recurring where workspace_id={zw} and description='Plano Z'"); zt1=ana.csrf(AD); zclk=lambda v_:[(lambda q_:(q_.ck.update(ana.ck),q_.req('POST','index.php?r=fixa.alternar',{'e':zw,'id':zfx,'ativa':v_,'_csrf':zt1}).st)[1])(C()) for _ in range(2)]
zst=lambda:sql(f'select active from gf_recurring where id={zfx}'); a1_=(zclk(0),zst()); a2_=(zclk(1),zst()); ana.get(f'index.php?r=fixas&e={zw}'); ok('dois cliques em Encerrar ou Reativar valem um',a1_==([303,303],'0') and a2_==([303,303],'1') and 'name="ativa" value="0"' in ana.t and sql(f"select count(*) from gf_audit where workspace_id={zw} and action in('fixa.encerrada','fixa.reativada')")=='2',(a1_,a2_))
# ---------- correções da 0.14.3
# o mesmo envio não grava duas vezes
TK=lambda cl:re.search(r'name="_envio" value="([\w-]{43})"',cl.t).group(1); JA='já tinha sido enviado'
def copia(cl): x_=C(); x_.ck=dict(cl.ck); x_.t=''; return x_
def envios(r_,f_,pg_,q_,nome):
    """Manda o formulário da página duas vezes ao mesmo tempo, e depois com um valor diferente."""
    unlock(); ana.get(pg_); b_={'_csrf':ana.csrf(),'_envio':TK(ana),**f_}; n0_=int(sql(q_))
    with ThreadPoolExecutor(2) as p_: st_=list(p_.map(lambda _:copia(ana).req('POST','index.php?r='+r_,b_).st,range(2)))
    n1_=int(sql(q_)); x_=copia(ana); x_.post(r_,b_); n2_=int(sql(q_)); ok('dois envios iguais gravam um: '+nome,st_==[303,303] and n1_==n0_+1==n2_ and JA in x_.t,(st_,n0_,n1_,n2_,c1(x_.t)[:200])); return b_
unlock(); zcg=zconta('Conta G','2025-01-01'); znv=f'index.php?r=lancamento.novo&e={zw}'; zqe=lambda d_:f"select count(*) from gf_entries where workspace_id={zw} and description like '{d_}%'"
b_=envios('lancamento.criar',{'e':zw,'type':'despesa','description':'Duplo Z','amount':'10','date':dia(0),'where':'c'+zcg,'category':zsa,'paid':'1'},znv,zqe('Duplo Z'),'lançamento')
ana.post('lancamento.criar',{**b_,'amount':'11'}); ok('quem volta e muda o valor faz outro lançamento',sql(zqe('Duplo Z'))=='2' and 'Lançamento salvo' in ana.t)
[ana.post('lancamento.criar',{k_:v_ for k_,v_ in b_.items() if k_!='_envio'}) for _ in range(2)]; ok('sem o código, nada muda',sql(zqe('Duplo Z'))=='4')
ana.get(znv); b_={**b_,'_envio':TK(ana),'_csrf':ana.csrf()}; ana.post('lancamento.criar',{**b_,'amount':'0'}); er_='maior que zero' in ana.t; ana.post('lancamento.criar',b_); ok('envio recusado pode ser corrigido e mandado de novo',er_ and sql(zqe('Duplo Z'))=='5')
Z('emprestimo.criar',{'direction':'fornecido','name':'Rep','amount':'1000','date':'2025-06-01','from':'','note':''}); zle=sql(f"select id from gf_loans where workspace_id={zw} and name='Rep'"); Z('investimento.salvar',{'name':'Inv Rep','kind':'outro','owner':''}); zie=sql(f"select id from gf_investments where workspace_id={zw} and name='Inv Rep'")
envios('emprestimo.criar',{'e':zw,'direction':'fornecido','name':'Rep2','amount':'50','date':'2025-06-01','from':'','note':''},f'index.php?r=emprestimos&e={zw}',f"select count(*) from gf_loans where workspace_id={zw}",'empréstimo')
envios('emprestimo.movimento',{'e':zw,'id':zle,'move':'pagamento','amount':'100','date':'2025-07-01','from':''},f'index.php?r=emprestimo&e={zw}&id={zle}',f'select count(*) from gf_entries where loan_id={zle}','pagamento de empréstimo')
envios('investimento.movimento',{'e':zw,'id':zie,'move':'aplicacao','amount':'100','date':'2025-07-01','from':''},f'index.php?r=investimento&e={zw}&id={zie}',f'select count(*) from gf_entries where investment_id={zie}','investimento')
envios('fixa.salvar',{'e':zw,'id':0,'version':0,'type':'despesa','description':'Fixa Rep','amount':'5','where':'c'+zcg,'category':zsa,'day':'1','start':f'{HOJE.year}-{HOJE.month:02d}'},f'index.php?r=fixas&e={zw}',f"select count(*) from gf_recurring where workspace_id={zw}",'conta fixa')
zbuy('Fatura Rep','100','2025-10'); envios('fatura.pagar',{'e':zw,'cartao':zk1,'mes':'2025-10','from':zcg,'amount':'20','date':'2025-10-15'},f'index.php?r=fatura&e={zw}&cartao={zk1}&mes=2025-10',f"select count(*) from gf_entries where card_id={zk1} and type='fatura'",'parte de uma fatura')
envios('espaco.criar',{'name':'Espaço Rep','kind':'casa','o':1},'index.php?r=inicio&o=1','select count(*) from gf_workspaces','espaço')
Z('veiculo.salvar',{'name':'Carro Rep','tank':'50'}); zve=sql(f"select id from gf_vehicles where workspace_id={zw} and name='Carro Rep'")
envios('veiculo.registrar',{'e':zw,'v':zve,'kind':'despesa','date':dia(0),'expense':'Multa','total':'30','outside':'1'},f'index.php?r=veiculo.registro&e={zw}&v={zve}&tipo=despesa',f'select count(*) from gf_vehicle_logs where vehicle_id={zve}','registro de veículo')
envios('veiculo.lembrete-salvar',{'e':zw,'v':zve,'id':0,'what':'IPVA','due_date':dia(90)},f'index.php?r=veiculo.lembrete&e={zw}&v={zve}',f'select count(*) from gf_vehicle_reminders where vehicle_id={zve}','lembrete')
unlock(); ana.post('organizacao.criar',{'name':'Org Rep','email':A},AD); b_={'name':'Org Rep','email':A,'current':PW[A],'_envio':TK(ana),'_csrf':ana.csrf()}; [ana.post('organizacao.criar',b_) for _ in range(2)]; ok('dois envios iguais gravam um: organização',sql("select count(*) from gf_orgs where name='Org Rep'")=='1' and JA in ana.t,c1(ana.t)[:300])
# parcelas em fatura com pagamento não mudam junto com as próximas
zp3=lambda d_:(Z('lancamento.criar',{'type':'despesa','description':d_,'amount':'300','date':'2025-03-01','where':'k'+zk2,'category':zsa,'invoice':'2025-03','parts':'3','amount_is':'total'}),sql(f"select id from gf_entries where workspace_id={zw} and description='{d_}' and part=1"))[1]
Z('cartao.salvar',{'name':'Cartão Y','closing_day':'5','due_day':'15','limit':''}); zk2=sql(f"select id from gf_cards where workspace_id={zw} and name='Cartão Y'"); ztv=zp3('TV Z'); Z('fatura.pagar',{'cartao':zk2,'mes':'2025-04','from':zcg,'amount':'100','date':'2025-04-15'})
zpv=lambda d_:sql(f"select group_concat(amount_cents,if(deleted_at is null,'','x') order by part) from gf_entries where workspace_id={zw} and part is not null and (description='{d_}' or description='{d_} 2')"); Z('lancamento.salvar',{'id':ztv,'version':zv('gf_entries',ztv),'description':'TV Z 2','amount':'50','date':'2025-03-01','where':'k'+zk2,'category':zsa,'invoice':'2025-03','scope':'proximas'})
ok('próxima parcela em fatura paga fica como está, com aviso',zpv('TV Z')=='5000,10000,5000' and '1 parcela ficou como estava' in ana.t,(zpv('TV Z'),c1(ana.t)[:300]))
Z('lancamento.excluir',{'id':ztv,'version':zv('gf_entries',ztv),'scope':'proximas'}); ok('nem é excluída com as outras',zpv('TV Z')=='5000x,10000,5000x' and '1 parcela ficou como estava' in ana.t,(zpv('TV Z'),c1(ana.t)[:300]))
zt4=zp3('Som Z'); Z('lancamento.excluir',{'id':sql(f"select id from gf_entries where group_key=(select group_key from gf_entries where id={zt4}) and part=3"),'version':'1','scope':'proximas'}); ok('sem próximas, não há aviso','ficou como estava' not in ana.t and 'Lançamento excluído' in ana.t)
# desfazer a importação com um lançamento de conta fixa que mudou de conta
sql(f"insert into gf_imports(workspace_id,user_id,status,data,created_at) values({zw},{uid[A]},'feita','{{\"account\":0,\"months\":[],\"n\":0,\"notes\":[]}}',utc_timestamp())"); zim=sql(f'select max(id) from gf_imports where workspace_id={zw}'); zci=zconta('Importada','2025-01-01'); sql(f'update gf_accounts set import_id={zim} where id={zci}')
Z('fixa.salvar',{'type':'despesa','description':'Fixa Imp','amount':'7','where':'c'+zci,'category':zsa,'day':'1','start':f'{HOJE.year}-{HOJE.month:02d}'}); ana.get(f'index.php?r=mes&e={zw}'); zfi=sql(f"select id from gf_recurring where workspace_id={zw} and description='Fixa Imp'"); zef=sql(f'select id from gf_entries where recurring_id={zfi} order by date limit 1')
Z('lancamento.salvar',{'id':zef,'version':'1','description':'Mudou de conta','amount':'7','date':dia(0),'where':'c'+zcg,'category':zsa}); Z('fixa.alternar',{'id':zfi,'ativa':'0'}); Z('importar.desfazer',{'id':zim},f'index.php?r=importar&e={zw}')
ok('desfazer a importação mantém o lançamento que foi para outra conta','Importação desfeita' in ana.t and sql(f'select count(*) from gf_accounts where id={zci}')=='0' and sql(f"select concat(account_id,':',amount_cents,':',recurring_id is null,':',deleted_at is null) from gf_entries where id={zef}")==f'{zcg}:700:1:1',(ana.st,c1(ana.t)[:300]))
# chave nova do agendamento
TG=lambda p_='',**h_:C().req('GET','index.php?r=tarefas'+p_,hdr={k_.replace('_','-'):v_ for k_,v_ in h_.items()}).st; KN=lambda:(ana.get(AD),re.search(r'X-Chave: (\w{40})',html.unescape(ana.t)).group(1))[1]
unlock(); ok('o agendamento antigo, com a chave no endereço, ainda funciona',TG('&chave='+KG)==200==TG(X_Chave=KG)); edu.post('administracao.agendamento',{},'index.php?r=inicio'); ok('só quem administra o sistema gera outra chave',edu.st==404 and KN()==KG)
ana.post('administracao.agendamento',{},AD); kn_=KN(); ok('chave nova vale só no cabeçalho, e a anterior para de funcionar',kn_!=KG and TG(X_Chave=kn_)==200 and [TG('&chave='+KG),TG('&chave='+kn_),TG(X_Chave=KG),TG()]==[404]*4 and kn_ not in sql("select v from gf_settings where k='agendamento_chave'") and sql("select count(*) from gf_audit where action='sistema.agendamento_chave'")=='1')
# ---------- desempenho da 0.14.4
ok('índice pelo mês da fatura',sql("select group_concat(column_name order by seq_in_index) from information_schema.statistics where table_schema='gf' and table_name='gf_entries' and index_name='gf_entries_invoice'")=='workspace_id,invoice_month')
r=php(f"foreach([1,{zw},{mw}] as $w){{$p=[['2025-06-30',true],['2099-12-31',false],['2025-12-31',false],[date('Y-m-d'),true]];$a=Gf\\Ledger::balancesAt($w,$p);foreach($p as $i=>$x)echo $a[$i]===Gf\\Ledger::balances($w,...$x)&&$a[$i]!==[]?'s':'n';$h=Gf\\Ledger::changes($w,$k=array_key_first($a[1]));echo array_sum(array_column($h,'v'))===$a[1][$k]?'s':'n';}}"); ok('saldos de várias datas de uma vez são os mesmos de um por um',r=='s'*15,r)
# a fatura que vence dentro do período entra, e a compra feita nele que vence fora, não
Z('cartao.salvar',{'name':'Cartão W','closing_day':'20','due_day':'31','limit':''}); zk3=sql(f"select id from gf_cards where workspace_id={zw} and name='Cartão W'"); [Z('lancamento.criar',{'type':'despesa','description':f'Período {m_}','amount':'10','date':f'2025-{m_}-02','where':'k'+zk3,'category':zsa,'invoice':f'2025-{m_}'}) for m_ in('01','02','03')]
zrp=lambda de_,ate_,c_:(ana.get(f'index.php?r=relatorios&e={zw}&periodo=datas&de={de_}&ate={ate_}&cartao={c_}&texto=Per%C3%ADodo'),sorted(set(re.findall(r'Período (\d\d)',ana.t))))[1]
ok('relatório por período usa o vencimento ou a compra',[zrp('2025-02-10','2025-02-28','fatura'),zrp('2025-02-10','2025-02-27','fatura'),zrp('2025-01-31','2025-03-30','fatura'),zrp('2025-02-02','2025-03-01','compra')]==[['02'],[],['01','02'],['02']],[zrp('2025-02-10','2025-02-28','fatura'),zrp('2025-02-10','2025-02-27','fatura'),zrp('2025-01-31','2025-03-30','fatura'),zrp('2025-02-02','2025-03-01','compra')])
if KIND=='apache':
    c=C().get(); as_=re.findall(r'(?:href|src)="(assets/[^"]+\.(?:css|js)\?v=\w+)"',c.t); hc_=[C().req('GET',x_).h['Cache-Control'] for x_ in as_]; ok('CSS e JavaScript ficam na cópia do navegador, e as páginas não',len(as_)==4 and all('immutable' in (x_ or '') for x_ in hc_) and c.h['Cache-Control']=='no-store' and not C().req('GET','sw.js').h['Cache-Control'],(as_,hc_))
    z=C().req('GET',as_[0],hdr={'Accept-Encoding':'gzip'}); ok('só os arquivos públicos vão comprimidos pelo .htaccess',z.h['Content-Encoding']=='gzip',dict(z.h))
# ---------- 0.15.0: crédito entre faturas e confirmação nos veículos
unlock(); Z('cartao.salvar',{'name':'Cartão V','closing_day':'5','due_day':'15','limit':'1000'}); zk4=sql(f"select id from gf_cards where workspace_id={zw} and name='Cartão V'")
zcv=lambda d_,v_,m_,i_=None,**x:(Z('lancamento.salvar' if i_ else 'lancamento.criar',{'type':'despesa','description':d_,'amount':v_,'date':m_+'-01','where':'k'+zk4,'category':zsa,'invoice':m_,**({'id':i_,'version':zv('gf_entries',i_)} if i_ else {}),**x}),sql(f"select max(id) from gf_entries where workspace_id={zw} and description='{d_}'"))[1]
zpg=lambda m_,v_:Z('fatura.pagar',{'cartao':zk4,'mes':m_,'from':zcg,'amount':v_,'date':m_+'-15'},f'index.php?r=fatura&e={zw}&cartao={zk4}&mes={m_}'); zfq=lambda m_:dict(re.findall(r'<dt>([^<]+)</dt><dd[^>]*>([^<]+)</dd>',ana.get(f'index.php?r=fatura&e={zw}&cartao={zk4}&mes={m_}').t))
zc1=zcv('Crédito A','100','2025-05'); zpg('2025-05','100'); zcv('Crédito A','70','2025-05',zc1); zca_=lambda i_=None:sql(f"select concat(amount_cents,':',deleted_at is null) from gf_entries where id={i_ or zc1}")
ok('mudar o valor de uma compra em fatura paga pede confirmação',ana.first==422 and zca_()=='10000:1' and 'Cartão V, maio de 2025.' in ana.t and 'name="faturas_pagas"' in ana.t and 'value="70"' in ana.t,c1(ana.t)[:400])
zcv('Crédito A','100','2025-05',zc1,person=uid[A]); ok('mudar outro campo não pede',ana.first==303 and sql(f'select person_id from gf_entries where id={zc1}')==str(uid[A]))
zcv('Crédito A','70','2025-05',zc1,faturas_pagas='1'); f1_,f2_=zfq('2025-05'),zfq('2025-06')
ok('o que sobra em uma fatura aparece como crédito, também em mês sem compras',f1_.get('Crédito para a próxima')=='R$ 30,00' and 'Crédito da anterior' not in f1_ and f2_.get('Crédito da anterior')==f2_.get('Crédito para a próxima')=='R$ 30,00' and f2_['Total']=='R$ 0,00',(f1_,f2_))
zcv('Crédito B','20','2025-06'); zcv('Crédito C','50','2025-08'); f2_,f3_=zfq('2025-06'),zfq('2025-08'); ok('o crédito abate as seguintes até acabar',f2_.get('Crédito para a próxima')=='R$ 10,00' and f3_.get('Crédito da anterior')=='R$ 10,00' and f3_.get('Falta pagar')=='R$ 40,00' and 'action="index.php?r=fatura.pagar"' in ana.t,(f2_,f3_))
zpg('2025-08','40,01'); ok('não deixa pagar o que o crédito já cobriu','Falta pagar só R$ 40,00' in ana.t); zpg('2025-08','40'); f3_=zfq('2025-08'); ok('com o crédito, a fatura fica paga',f3_.get('Falta pagar')=='R$ 0,00' and 'action="index.php?r=fatura.pagar"' not in ana.t,f3_)
ana.get(f'index.php?r=irpf&e={zw}&ano=2025'); ok('IRPF conta a compra coberta pelo crédito',all(x_ in c1(ana.t) for x_ in('Crédito B','Crédito C')))
c=C(); c.ck=dict(ana.ck); z=c.req('GET',f'index.php?r=fatura&e={zw}&cartao={zk4}&mes=2025-08&formato=pdf'); ok('PDF da fatura com crédito',z.st==200 and z.t.startswith('%PDF'),z.st)
ana.get(f'index.php?r=cartoes&e={zw}'); l1_='R$ 1.000,00' in ana.t; zcv('Crédito A','100','2025-05',zc1,faturas_pagas='1'); f2_,f3_=zfq('2025-06'),zfq('2025-08'); ok('desfeita a sobra, o crédito some e a fatura volta a ficar em aberto',l1_ and f2_.get('Falta pagar')=='R$ 20,00' and f3_.get('Falta pagar')=='R$ 10,00' and not any('Crédito' in k_ for k_ in [*f2_,*f3_]),(l1_,f2_,f3_))
ana.get(f'index.php?r=mes&e={zw}'); ok('o que ficou em aberto aparece nos atrasados','Cartão V, junho de 2025' in ana.t and 'Cartão V, agosto de 2025' in ana.t,c1(ana.t)[:500])
zdl=lambda i_,**x:Z('lancamento.excluir',{'id':i_,'version':zv('gf_entries',i_),**x}); zdl(zc1); ok('excluir compra de fatura paga pede confirmação',ana.first==422 and zca_()=='10000:1' and 'Cartão V, maio de 2025.' in ana.t and 'Excluir assim mesmo' in ana.t and 'name="faturas_pagas" value="1"' in ana.t,c1(ana.t)[:400])
zfx_={k_:html.unescape(v_) for k_,v_ in re.findall(r'type="hidden" name="(\w+)" value="([^"]*)"',ana.t[ana.t.index('<main'):])}; ana.post('lancamento.excluir',zfx_); ok('confirmada, a exclusão vale e pode ser desfeita',zca_()=='10000:0' and 'Lançamento excluído' in ana.t and 'Desfazer' in ana.t,(zfx_.keys(),c1(ana.t)[:300])); Z('lancamento.restaurar',{'id':zc1})
AV='já havia pagamento nesta fatura: '; ok('desfazer a exclusão avisa da fatura paga',zca_()=='10000:1' and 'Lançamento restaurado. Atenção, '+AV+'Cartão V, maio de 2025 (falta pagar R$ 0,00).' in ana.t,c1(ana.t)[:300])
zcn=zcv('Esquecida','25','2025-05'); ok('compra nova em fatura paga é gravada, com aviso',zca_(zcn)=='2500:1' and AV+'Cartão V, maio de 2025 (falta pagar R$ 25,00).' in ana.t,c1(ana.t)[:300]); zdl(zcn,faturas_pagas='1')
Z('lancamento.criar',{'type':'receita','description':'Estorno V','amount':'5','date':'2025-05-02','where':'k'+zk4,'category':cat('Salário',zw),'invoice':'2025-05'}); ok('estorno mostra o crédito',AV+'Cartão V, maio de 2025 (crédito de R$ 5,00).' in ana.t,c1(ana.t)[:300]); zdl(sql(f"select id from gf_entries where workspace_id={zw} and description='Estorno V'"),faturas_pagas='1')
Z('lancamento.criar',{'type':'despesa','description':'Parc V','amount':'30','date':'2025-04-01','where':'k'+zk4,'category':zsa,'invoice':'2025-04','parts':'3','amount_is':'total'}); ok('parcelas avisam só da fatura paga',AV+'Cartão V, maio de 2025 (falta pagar R$ 10,00).' in ana.t and '3 parcelas criadas' in ana.t,c1(ana.t)[:300])
zcs=zcv('Crédito S','5','2025-09'); zdl(zcs); ok('em fatura sem pagamento, nada muda',AV not in ana.t and ana.first==303 and zca_(zcs)=='500:0')
# o valor de um gasto de veículo parcelado não muda uma fatura paga sem a pessoa confirmar
Z('cartao.salvar',{'name':'Cartão U','closing_day':'5','due_day':'15','limit':''}); zk5=sql(f"select id from gf_cards where workspace_id={zw} and name='Cartão U'"); zvg=lambda i_=0,**x:Z('veiculo.registrar',{'v':zve,'id':i_,'version':zv('gf_vehicle_logs',i_) if i_ else 0,'kind':'despesa','date':'2025-05-01','expense':'Seguro','total':'300','where':'k'+zk5,'invoice':'2025-05','parts':'3',**x})
zvg(); zlg=sql(f"select max(id) from gf_vehicle_logs where vehicle_id={zve}"); zvp=lambda:sql(f"select group_concat(amount_cents order by part) from gf_entries where vehicle_log_id={zlg} and deleted_at is null"); Z('fatura.pagar',{'cartao':zk5,'mes':'2025-06','from':zcg,'amount':'100','date':'2025-06-15'})
zvg(zlg,note='só a observação'); ok('mudar outro campo não pede confirmação',sql(f'select note from gf_vehicle_logs where id={zlg}')=='só a observação' and 'Despesa salva' in ana.t)
zvg(zlg,total='150'); ok('mudar o valor avisa qual fatura paga muda e não grava',ana.first==422 and zvp()=='10000,10000,10000' and 'Cartão U, junho de 2025.' in ana.t and 'Cartão U, maio' not in ana.t and 'name="faturas_pagas"' in ana.t and 'value="150"' in ana.t,c1(ana.t)[:400])
zvg(zlg,total='150',faturas_pagas='1'); ok('com a confirmação, grava',zvp()=='5000,5000,5000' and 'Despesa salva' in ana.t,c1(ana.t)[:300]); zvg(zlg,total='150',outside='1'); ok('tirar das contas também avisa',ana.first==422 and zvp()=='5000,5000,5000')
zvd=lambda **x:Z('veiculo.excluir-registro',{'id':zlg,'version':zv('gf_vehicle_logs',zlg),**x}); zvd(); ok('excluir o registro avisa qual fatura paga muda e não exclui',ana.first==422 and zvp()=='5000,5000,5000' and 'Cartão U, junho de 2025.' in ana.t and 'Excluir assim mesmo' in ana.t,c1(ana.t)[:400])
zvd(faturas_pagas='1'); ok('com a confirmação, o registro é excluído',zvp()=='NULL' and 'Registro excluído' in ana.t,c1(ana.t)[:300])
Z('veiculo.restaurar-registro',{'id':zlg}); ok('desfazer a exclusão do registro avisa da fatura paga',zvp()=='5000,5000,5000' and 'Registro restaurado. Atenção, '+AV+'Cartão U, junho de 2025 (crédito de R$ 50,00).' in ana.t,c1(ana.t)[:300])
zvg(total='60',invoice='2025-06',parts='1'); ok('gasto novo de veículo em fatura paga é gravado, com aviso','Despesa salva. Atenção, '+AV+'Cartão U, junho de 2025 (falta pagar R$ 10,00).' in ana.t,c1(ana.t)[:300])
# espaço grande não esgota a memória nem para os outros
NG=60_000; Z('espaco.criar',{'name':'Gigante','kind':'casa','o':1},'index.php?r=inicio&o=1'); gg=sql("select id from gf_workspaces where name='Gigante'"); sql(f"insert into gf_accounts(workspace_id,name,kind,opening_cents,opening_date,updated_at) values({gg},'G','corrente',0,'2020-01-01',utc_timestamp())"); ga_=sql(f'select id from gf_accounts where workspace_id={gg}'); gc_=sql(f"select id from gf_categories where workspace_id={gg} and type='despesa' limit 1")
sql(f"insert into gf_entries(workspace_id,type,date,description,amount_cents,account_id,category_id,person_id,paid,created_at,updated_at) select {gg},'despesa','2025-01-01',concat('Compra número ',seq),100,{ga_},{gc_},{uid[A]},1,utc_timestamp(),utc_timestamp() from seq_1_to_{NG}"); unlock(); sql("update gf_workspaces set backup_every='dia',backup_at=null,backup_tried_at=null,backup_failed=0")
z=C().req('GET','index.php?r=tarefas',hdr={'X-Chave':KN()}); ok('espaço grande entra no backup sem parar os outros',z.st==200 and sql(f'select backup_at is not null,backup_failed from gf_workspaces where id={gg}')=='1\t0' and sql("select count(*) from gf_workspaces w join gf_orgs o on o.id=w.org_id where o.suspended_at is null and exists(select 1 from gf_entries e where e.workspace_id=w.id) and (w.backup_at is null or w.backup_failed=1)")=='0',(z.st,sql('select id,name,backup_at,backup_failed from gf_workspaces')))
fg_=sql(f'select file from gf_backups where workspace_id={gg} order by id desc limit 1'); ng_=php(f"$b=substr(file_get_contents('{ROOT}app/storage/backups/{fg_}'),strlen('GERENCIADOR-FINANCEIRO-BACKUP 1 aberto')+1);ini_set('memory_limit','-1');echo count(json_decode(gzdecode($b),true)['tables']['gf_entries']);"); ok('o backup do espaço grande traz todos os lançamentos',ng_==str(NG),ng_)
unlock(); bg_=sql(f'select id from gf_backups where workspace_id={gg} order by id desc limit 1'); ng0=znovo(); ana.post('backup.restaurar',{'e':gg,'id':bg_,'current':PW[A],'phrase':'restaurar backup'},f'index.php?r=restaurar&e={gg}&id={bg_}'); gr_=znovo(); sg_=lambda w_:sql(f"select count(*),sum(amount_cents),md5(group_concat(description order by id separator '')) from gf_entries where workspace_id={w_} and id%97<>98"); ok('o backup do espaço grande restaura igual',gr_!=ng0 and sg_(gr_)==sg_(gg),(c1(ana.t)[:300],sg_(gr_),sg_(gg)))
unlock(); ana.post('espaco.apagar-enviar',{'id':gg,'current':PW[A],'phrase':'confirmo que quero apagar o espaço Gigante'},f'index.php?r=espaco.apagar&id={gg}'); ok('o espaço grande pode ser apagado, com o último backup',sql(f'select count(*) from gf_workspaces where id={gg}')=='0' and 'apagado. O último backup' in ana.t,c1(ana.t)[:300]); sql(f'delete from gf_entries where workspace_id={gr_}')
r=json.loads(php(r"""$a=['name'=>'x{"}','k'=>',"tables":{','tables'=>['gf_a'=>[],'gf_b'=>[['id'=>1,'t'=>'a}"{],[\\'],['id'=>2,'t'=>'ção']]]];$j=json_encode($a,JSON_UNESCAPED_UNICODE);$s=Gf\BackupRows::split($j,9);$o=[array_map('iterator_to_array',$s['tables'])==$a['tables'],$s['name']===$a['name'],count($s['tables']['gf_b'])];foreach([substr($j,0,-1),$j.' ',str_replace('[{','[ {',$j),str_replace('},{','},',$j),'{"a":1,"tables":{}}','{"a":1,"tables":{"gf_a":[{"b":{}}]}}'] as $x)$o[]=Gf\BackupRows::split($x,9)===null;$o[]=Gf\BackupRows::split($j,1)===null;echo json_encode($o);""")); ok('leitura aos poucos devolve os mesmos registros e recusa arquivo torto',r==[True,True,2]+[True]*7,r)
# ---------- conta
ana.get('index.php?r=espaco.registro&id=1'); reg=ana.t
while (m:=re.search(r'antes=(\d+)',ana.t)): ana.get('index.php?r=espaco.registro&id=1&antes='+m.group(1)); reg+=ana.t
ok('registro mostra quem fez o quê',all(x in reg for x in('Edu Prado','Convidou','Renomeou o espaço','Pagou fatura','Encerrou conta fixa')))
unlock();fresh(E);NEW='cavalo verde pinta muro'; other=full(E); fresh(E)
edu.post('seguranca.senha',{'password':NEW,'password2':NEW,'current':'errada','code':totp(SEC[E])},'index.php?r=seguranca'); ok('trocar senha exige a senha atual','atual está incorreta' in edu.t)
bef=edu.ck['gf_sessao'];MAIL.clear();edu.post('seguranca.senha',{'password':NEW,'password2':NEW,'current':PW[E],'code':totp(SEC[E])},'index.php?r=seguranca'); ok('troca a senha','Senha alterada' in edu.t,edu.t)
av_=lambda em_,*t_:len(MAIL)==1 and f'To: {em_}' in MAIL[0] and all(x_ in mailtext() for x_ in t_); ok('a pessoa é avisada da troca de senha',av_(E,'foi trocada em','Endereço IP'),MAIL)
other.get('index.php?r=inicio'); ok('trocar a senha encerra os outros acessos','name="password"' in other.t and edu.ck['gf_sessao']!=bef); PW[E]=NEW
MAIL.clear();unlock();c=C();s=time.time();c.post('esqueci.enviar',{'email':L},'index.php?r=esqueci');t1=time.time()-s;time.sleep(1);d=C();s=time.time();d.post('esqueci.enviar',{'email':'nada@exemplo.test'},'index.php?r=esqueci');t2=time.time()-s
ok('recuperação responde igual para conta inexistente',re.findall('role="status">([^<]+)',c.t)==re.findall('role="status">([^<]+)',d.t)!=[] and abs(t1-t2)<1 and len(MAIL)==1,(t1,t2,len(MAIL)))
rt=re.search(r't=([\w-]{43})',mailtext()).group(1); ok('token de recuperação não fica no banco',rt not in sql('select * from gf_password_resets')); ok('link usa o endereço configurado','https://exemplo.test/financeiro/' in mailtext())
NEW='sapo rosa compra trem'; MAIL.clear(); c=C();c.post('redefinir.enviar',{'t':rt,'password':NEW,'password2':NEW},'index.php?r=redefinir&t='+rt); ok('redefine a senha','Senha alterada' in c.t,c.t); ok('a pessoa é avisada da senha redefinida',av_(L,'redefinida','link de recuperação'),MAIL)
lia.get('index.php?r=inicio'); ok('redefinir encerra os acessos','name="password"' in lia.t)
c=C().req('GET','index.php?r=redefinir&t='+rt); ok('link de recuperação só vale uma vez',c.st==404); PW[L]=NEW
unlock(); MAIL.clear(); [C().post('esqueci.enviar',{'email':L},'index.php?r=esqueci') for _ in range(2)]; time.sleep(1); tk2=[re.search(r't=([\w-]{43})',base64.b64decode(m_.split('\n\n',1)[1]).decode() if 'base64' in m_.split('\n\n',1)[0] else m_).group(1) for m_ in MAIL]; v1_=[C().req('GET','index.php?r=redefinir&t='+x_).st for x_ in tk2]; c=C(); NEW='pato cinza lava janela'; c.post('redefinir.enviar',{'t':tk2[0],'password':NEW,'password2':NEW},'index.php?r=redefinir&t='+tk2[0]); PW[L]=NEW; ok('pedido novo não cancela o link anterior, e a troca cancela todos',v1_==[200,200] and C().req('GET','index.php?r=redefinir&t='+tk2[1]).st==404 and 'Senha alterada' in c.t,(v1_,c.st)); unlock()
c=login1(L); ok('após redefinir ainda pede o segundo código','r=codigo.enviar' in c.t)
c=full(L);ck=dict(c.ck);c.csrf('index.php?r=seguranca');c.post('sair',{}); d=C();d.ck=ck;d.get('index.php?r=inicio'); ok('sair invalida o cookie','name="password"' in d.t)
sql("update gf_sessions set expires_at=utc_timestamp()-interval 1 second"); ana.get('index.php?r=inicio'); ok('sessão vencida pede login','name="password"' in ana.t)
unlock();sh(PHP,'sh','-c',f"echo {A} > {ROOT}app/storage/redefinir-2fa.txt; chown www-data {ROOT}app/storage/redefinir-2fa.txt")
c=login1(A,'errada errada'); ok('socorro por arquivo exige a senha',sh(PHP,'ls',ROOT+'app/storage/redefinir-2fa.txt').returncode==0)
MAIL.clear(); c=login1(A); ok('a pessoa é avisada quando a hospedagem desliga a verificação',av_(A,'desligada','arquivo criado na hospedagem'),MAIL); ok('socorro por arquivo refaz o autenticador','svg' in c.t and sh(PHP,'ls',ROOT+'app/storage/redefinir-2fa.txt').returncode!=0); ok('códigos antigos cancelados',sql(f"select count(*) from gf_recovery_codes where user_id={uid[A]}")=='0')
# ---------- unidade: vetores do RFC 6238
r=sh(PHP,'php','-r',"require '%sapp/vendor/autoload.php';$s=Gf\\Totp::base32('12345678901234567890');foreach([59,1111111109,1111111111,1234567890,2000000000,20000000000] as $t)echo Gf\\Totp::code($s,intdiv($t,30)),' ';"%ROOT).stdout.split()
ok('códigos conferem com o RFC 6238',r==['287082','081804','050471','005924','279037','353130'],r)
# ---------- PDF: o que não existe na fonte vira "?", com ou sem a mbstring
r=sh(PHP,'php','-r',"require '%sapp/vendor/autoload.php';echo bin2hex((new ReflectionMethod('Gf\\Pdf','enc'))->invoke(null,'São João € “ç” ₿ 漢'));"%ROOT).stdout
ok('PDF mantém acentos e troca o resto por ?',bytes.fromhex(r)=='São João € “ç” ? ?'.encode('cp1252'),r)
# ---------- avisos de versões futuras do PHP
r=sh(PHP,'php','-r',"require '%sapp/vendor/autoload.php';ob_start();Gf\\App::run();ob_end_clean();trigger_error('antiga',E_USER_DEPRECATED);echo 'seguiu ';try{trigger_error('falha',E_USER_WARNING);}catch(ErrorException $e){echo 'parou';}"%ROOT)
ok('função obsoleta não derruba o sistema, mas aviso de falha para',r.stdout.strip()=='seguiu parou',r.stdout+r.stderr)
dep=[l for l in subprocess.run(['docker','logs',PHP],capture_output=True,text=True).stderr.splitlines() if 'Deprecated' in l]; ok('o código não usa nada obsoleto nesta versão do PHP',not dep,dep[:3])
if KIND=='apache':
    sh(PHP,'sh','-c',f'echo segredo > {ROOT}error_log'); c=C().req('GET','error_log'); ok('error_log do PHP não abre pela web',c.st==403 and 'segredo' not in c.t,c.st); sh(PHP,'rm',ROOT+'error_log')
log=sh(PHP,'sh','-c',f'cat {ROOT}app/storage/logs/*.php').stdout; errs=[l for l in log.splitlines() if l.startswith('[') and '1045' not in l and 'data not accepted' not in l and 'UserError: O backup tem dados inválidos' not in l]; ok('recusa do servidor de e-mail fica no log uma vez',log.count('data not accepted')==1+recusas)
ok('nenhum erro inesperado no log',not errs,errs); ok('senhas não aparecem no log',not any(p in log for p in PW.values()) and 'senha-teste' not in log)
print(f'\n{n-len(fails)} de {n} passaram'); sys.exit(bool(fails))
