"""Testes de ponta a ponta contra o ZIP gerado. Uso: run.py <porta> <container-php> <container-db> <apache|embutido>"""
import base64,hashlib,hmac,html,http.client,json,re,socket,socketserver,struct,subprocess,sys,threading,time,urllib.parse as U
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
MAIL=[]
class S(socketserver.StreamRequestHandler):
    def handle(s):
        w=lambda x:s.wfile.write((x+'\r\n').encode()); w('220 teste');d=False;buf=[]
        for l in s.rfile:
            l=l.decode('utf8','replace').rstrip('\r\n')
            if d:
                if l=='.': MAIL.append('\n'.join(buf));d=False;buf=[];w('250 ok')
                else: buf.append(l)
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
c.req('POST','index.php',{**form,'db_pass':'errada'}); ok('erro de banco não mostra detalhes',c.st==422 and 'SQLSTATE' not in c.t and 'errada' not in c.t,c.t)
c.req('POST','index.php',form)
if KIND!='apache':
    ok('MariaDB antigo pede confirmação','accept_old' in c.t and sql("show tables")=='',c.t); c.req('POST','index.php',{**form,'accept_old':'1'})
ok('instalação conclui','Instalação concluída' in c.t,c.t)
c.req('POST','index.php',form); ok('instalador se bloqueia','Instalação concluída' not in c.t and c.st in(403,405,404),(c.st,c.t))
ok('chave apagada e config privada',sh(PHP,'ls',ROOT+'app/storage/chave-instalacao.php').returncode!=0 and sh(PHP,'stat','-c','%a',ROOT+'app/config/config.php').stdout.strip()=='600')
ip=json.loads(subprocess.run(['docker','inspect',PHP],capture_output=True,text=True).stdout)[0]['NetworkSettings']['Networks']; gw=list(ip.values())[0]['Gateway']
def smtp(): 
    sh(PHP,'php','-r',"$f='%sapp/config/config.php';$c=require $f;$c['smtp']=['host'=>'%s','port'=>%d,'security'=>'none','user'=>'','pass'=>'','from'=>'sis@exemplo.test'];file_put_contents($f,'<?php return '.var_export($c,true).';');"%(ROOT,gw,srv.server_address[1]))
    time.sleep(5)  # o opcache pode levar alguns segundos para notar o arquivo novo
# ---------- arquivos e cabeçalhos
secret=sh(PHP,'php','-r',"echo (require '%sapp/config/config.php')['app_key'];"%ROOT).stdout
paths=['app/config/config.php','app/src/App.php','app/migrations/001.php','app/vendor/autoload.php','app/views/login.php','app/storage/logs/erros-%s.php'%time.strftime('%Y-%m',time.gmtime())]
if KIND=='apache': paths+=['app/vendor/composer/installed.json','MANUAL.txt','.htaccess','app/','assets/','app/storage/']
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
c=C();c.csrf('index.php?r=entrar');old=c.ck['gf_sessao'];c.post('entrar.enviar',{'email':A,'password':PW[A]})
ok('primeiro acesso exige ativar o autenticador','svg' in c.t and 'ativar' in c.t,c.t); ok('sessão muda no login',c.ck['gf_sessao']!=old)
for r in('inicio','seguranca','espaco&id=1'): 
    d=C();d.ck=dict(c.ck);d.req('GET','index.php?r='+r);ok('sem 2ª etapa não entra: '+r,d.st==303 and 'codigo' in d.loc,(d.st,d.loc))
c.post('ativar.enviar',{'code':'000000'}); ok('código errado não ativa','incorreto' in c.t)
RC=enroll(c,A); ok('ativa e mostra 10 códigos',len(RC)==10,c.t); c.get(); ok('entra no sistema','Meus espaços' in c.t)
ok('nome com HTML aparece como texto','<b>x</b>' not in c.t and '&lt;b&gt;x' in c.t)
ana=c
ok('segredo do autenticador cifrado no banco',SEC[A] not in sql('select totp_secret from gf_users'))
ok('token da sessão não fica no banco',ana.ck['gf_sessao'] not in sql('select * from gf_sessions'))
c=login1(A); code=totp(SEC[A]); c.post('codigo.enviar',{'code':code}); ok('código já usado é recusado','já usado' in c.t,c.t)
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
smtp()
def invite(cl,wid,em,role):
    cl.post('espaco.convidar',{'id':wid,'email':em,'role':role},f'index.php?r=espaco&id={wid}'); m=re.search(r'id="link" class="break">([^<]+)',cl.t)
    return U.parse_qs(U.urlparse(html.unescape(m.group(1))).query)['t'][0] if m else None
def register(tok,em):
    cl=C();cl.post('convite.cadastrar',{'t':tok,'name':NAME[em],'password':PW[em],'password2':PW[em]},'index.php?r=convite&t='+tok);enroll(cl,em);return cl.get()
tk=invite(ana,1,E,'editor'); ok('convite por e-mail',tk and len(MAIL)==1 and tk in mailtext().replace('=\n',''),MAIL[-1:])
ok('token do convite não fica no banco',tk not in sql('select * from gf_invites'))
edu=register(tk,E); ok('convidado cria conta e vê o espaço','Casa' in edu.t,edu.t)
c=C().req('GET','index.php?r=convite&t='+tk); ok('convite usado não vale de novo',c.st==404)
lia=register(invite(ana,1,L,'leitor'),L)
# xavier tem espaço próprio; entra por convite e é removido
xav=register(invite(ana,1,X,'editor'),X); xav.post('espaco.criar',{'name':'Loja do Xavier','kind':'negocio'},'index.php'); xw=re.search(r'espaco.registro&amp;id=(\d+)',xav.t).group(1)
uid={e_:sql(f"select id from gf_users where email='{e_}'") for e_ in(A,E,L,X)}
ana.post('espaco.remover',{'id':1,'user':uid[X]},'index.php?r=espaco&id=1'); ok('administrador remove pessoa','Pessoa removida' in ana.t)
xav.get('index.php?r=espaco&id=1'); ok('removido perde o acesso na hora',xav.st==404)
for who,cl in(('dona de outro espaço',ana),('editor',edu),('leitor',lia)):
    cl.get('index.php?r=espaco&id='+xw); ok(f'{who} não vê espaço alheio',cl.st==404 and 'Xavier' not in cl.t)
def deny(cl,who,r,f,codes):
    cl.csrf('index.php?r=seguranca'); before=sql('select * from gf_members order by 1,2;select * from gf_workspaces;select id,workspace_id,email from gf_invites'); cl.post(r,f,follow=False)
    ok(f'{who} não pode {r}',cl.st in codes and before==sql('select * from gf_members order by 1,2;select * from gf_workspaces;select id,workspace_id,email from gf_invites'),(cl.st,cl.t))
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
ana.post('espaco.papel',{'id':1,'user':uid[E],'role':'admin'},'index.php?r=espaco&id=1')
ana.get('index.php?r=espaco&id=1');edu.get('index.php?r=espaco&id=1');v=re.search(r'name="version" value="(\d+)"',ana.t).group(1)
f=[(ana,{'id':1,'version':v,'name':'Casa da Ana','_csrf':ana.csrf()}),(edu,{'id':1,'version':v,'name':'Casa do Edu','_csrf':edu.csrf()})]
with ThreadPoolExecutor(2) as p: list(p.map(lambda z:z[0].req('POST','index.php?r=espaco.salvar',z[1]),f))
ana.get('index.php?r=espaco&id=1');edu.get('index.php?r=espaco&id=1'); msg=[('Nome salvo' in q.t,'Outra pessoa alterou' in q.t) for q in(ana,edu)]
ok('duas edições simultâneas: uma salva e a outra é avisada',sorted(msg)==[(False,True),(True,False)],msg)
bad=0
for _ in range(6):
    sql(f"update gf_members set role='admin' where workspace_id=1 and user_id in({uid[A]},{uid[E]})"); unlock()
    f=[(ana,{'id':1,'user':uid[A],'role':'leitor','_csrf':ana.csrf('index.php?r=seguranca')}),(edu,{'id':1,'user':uid[E],'role':'leitor','_csrf':edu.csrf('index.php?r=seguranca')})]
    with ThreadPoolExecutor(2) as p: st=list(p.map(lambda z:z[0].req('POST','index.php?r=espaco.papel',z[1]).st,f))
    if sql("select count(*) from gf_members where workspace_id=1 and role='admin'")!='1' or 500 in st: bad+=1
ok('dois administradores saindo juntos nunca deixam o espaço sem administrador',bad==0,bad)
sql(f"update gf_members set role='admin' where workspace_id=1 and user_id={uid[A]};update gf_members set role='editor' where workspace_id=1 and user_id={uid[E]}")
with ThreadPoolExecutor(12) as p: st=list(p.map(lambda i:(lambda q:(q.st,'Lia Costa' in q.t))((lambda z:(setattr(z,'ck',dict([ana,edu,lia][i%3].ck)),z.get('index.php?r=espaco&id=1'))[1])(C())),range(90)))
ok('90 acessos de 3 pessoas ao mesmo tempo sem erro',all(s==(200,True) for s in st),set(st))
# ---------- conta
ana.get('index.php?r=espaco.registro&id=1'); ok('registro mostra quem fez o quê',all(x in ana.t for x in('Edu Prado','Convidou','Renomeou o espaço')),ana.t)
unlock();fresh(E);NEW='cavalo verde pinta muro'; other=full(E); fresh(E)
edu.post('seguranca.senha',{'password':NEW,'password2':NEW,'current':'errada','code':totp(SEC[E])},'index.php?r=seguranca'); ok('trocar senha exige a senha atual','atual está incorreta' in edu.t)
bef=edu.ck['gf_sessao'];edu.post('seguranca.senha',{'password':NEW,'password2':NEW,'current':PW[E],'code':totp(SEC[E])},'index.php?r=seguranca'); ok('troca a senha','Senha alterada' in edu.t,edu.t)
other.get('index.php?r=inicio'); ok('trocar a senha encerra os outros acessos','name="password"' in other.t and edu.ck['gf_sessao']!=bef); PW[E]=NEW
MAIL.clear();unlock();c=C();s=time.time();c.post('esqueci.enviar',{'email':L},'index.php?r=esqueci');t1=time.time()-s;time.sleep(1);d=C();s=time.time();d.post('esqueci.enviar',{'email':'nada@exemplo.test'},'index.php?r=esqueci');t2=time.time()-s
ok('recuperação responde igual para conta inexistente',re.findall('role="status">([^<]+)',c.t)==re.findall('role="status">([^<]+)',d.t)!=[] and abs(t1-t2)<1 and len(MAIL)==1,(t1,t2,len(MAIL)))
rt=re.search(r't=([\w-]{43})',mailtext()).group(1); ok('token de recuperação não fica no banco',rt not in sql('select * from gf_password_resets')); ok('link usa o endereço configurado','https://exemplo.test/financeiro/' in mailtext())
NEW='sapo rosa compra trem'; c=C();c.post('redefinir.enviar',{'t':rt,'password':NEW,'password2':NEW},'index.php?r=redefinir&t='+rt); ok('redefine a senha','Senha alterada' in c.t,c.t)
lia.get('index.php?r=inicio'); ok('redefinir encerra os acessos','name="password"' in lia.t)
c=C().req('GET','index.php?r=redefinir&t='+rt); ok('link de recuperação só vale uma vez',c.st==404); PW[L]=NEW
c=login1(L); ok('após redefinir ainda pede o segundo código','r=codigo.enviar' in c.t)
c=full(L);ck=dict(c.ck);c.csrf('index.php?r=seguranca');c.post('sair',{}); d=C();d.ck=ck;d.get('index.php?r=inicio'); ok('sair invalida o cookie','name="password"' in d.t)
sql("update gf_sessions set expires_at=utc_timestamp()-interval 1 second"); ana.get('index.php?r=inicio'); ok('sessão vencida pede login','name="password"' in ana.t)
unlock();sh(PHP,'sh','-c',f"echo {A} > {ROOT}app/storage/redefinir-2fa.txt; chown www-data {ROOT}app/storage/redefinir-2fa.txt")
c=login1(A,'errada errada'); ok('socorro por arquivo exige a senha',sh(PHP,'ls',ROOT+'app/storage/redefinir-2fa.txt').returncode==0)
c=login1(A); ok('socorro por arquivo refaz o autenticador','svg' in c.t and sh(PHP,'ls',ROOT+'app/storage/redefinir-2fa.txt').returncode!=0); ok('códigos antigos cancelados',sql(f"select count(*) from gf_recovery_codes where user_id={uid[A]}")=='0')
# ---------- unidade: vetores do RFC 6238
r=sh(PHP,'php','-r',"require '%sapp/vendor/autoload.php';$s=Gf\\Totp::base32('12345678901234567890');foreach([59,1111111109,1111111111,1234567890,2000000000,20000000000] as $t)echo Gf\\Totp::code($s,intdiv($t,30)),' ';"%ROOT).stdout.split()
ok('códigos conferem com o RFC 6238',r==['287082','081804','050471','005924','279037','353130'],r)
log=sh(PHP,'sh','-c',f'cat {ROOT}app/storage/logs/*.php').stdout; errs=[l for l in log.splitlines() if l.startswith('[') and '1045' not in l]
ok('nenhum erro inesperado no log',not errs,errs); ok('senhas não aparecem no log',not any(p in log for p in PW.values()) and 'senha-teste' not in log)
print(f'\n{n-len(fails)} de {n} passaram'); sys.exit(bool(fails))
