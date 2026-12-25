import sys; sys.path.insert(0,'.')
from lib import *
def M():
    return dict(gold=mat('gold','#d8b98c',.22,1),ivory=mat('iv',IVORY,.32,coat=.3,sss=.05),forest=mat('fo',FOREST,.25,coat=.6),sage=mat('sa',SAGE,.45),rose=mat('ro',ROSE,.4),
      glass=mat('gl','#ffffff',.02,trans=1,ior=1.45),green=mat('gg','#2f6b4f',.02,trans=1,ior=1.45),amber=mat('am','#d9a05a',.03,trans=1,ior=1.36),frost=mat('fr','#eef4ec',.28,trans=1,ior=1.3),
      stone=mat('st','#efe8d8',.8,bump=.25,scale=9),leaf=mat('lf','#2f5a3c',.42,sss=.08,coat=.25),leaf2=mat('l2','#7f9c7c',.5,sss=.08),stem=mat('sm','#5b5a3c',.6))
def wall(c,rough=.75): return mat('wall',c,rough,bump=.06,scale=14)
def stage(w,h,x,side,back,dark=False,warm='#fff1dc',top=2.9):
    """Lights and camera: wide puts the things on one side, tall and square put them over the middle, above the words."""
    k=.5 if dark else 1
    area((x-5*side,-4,6),(x,0,.8),2.2,900*(1.15 if dark else 1),warm); area((x+4*side,-3,3),(x,0,.8),3,160,'#e6f0ea'); area((x,-6,5),(x,0,.6),5,170*k)
    if dark: area((x+2.5*side,3.6,3.6),(x,0,1),1.6,420,'#f3d9a8')
    world(back,.42*k); bpy.context.scene.view_settings.exposure=.12 if dark else .42
    a=w/h
    if a>2.2: camera((0,-14,2.5),(0,0,1.32),51,4,(x,0,.9))
    elif a>1.2: camera((x*.45,-14,2.6),(x*.45,0,1.5),64 if a<1.6 else 58,4,(x,0,.9))
    elif a>.95: camera((x,-14,2.7),(x,0,1.35),88,4,(x,0,.9))
    else: camera((x,-14,2.9),(x,0,2.25),66,4,(x,0,.9),(0,-.19))
def ground(c,archc,x,side,m,h=3.4,w=2.5):
    sweep(wall(c)); arch(wall(archc),w,h,(x+.1,2.1,0))
def skincare(w,h,side=1):
    m=M(); x=side*2.5; ground('#efe9db','#d9e2d3',x,side,m)
    cyl(1.2,.34,m['stone'],(x,.35,0),.03); cyl(.66,.62,m['stone'],(x+side*1.55,.75,0),.03)
    dropper(m['glass'],m['gold'],m['amber'],(x-side*.4,.05,.342),1.25); jar(m['ivory'],m['gold'],(x+side*.55,0,.342),.5,.42,.9)
    pump(m['forest'],m['gold'],(x+side*1.55,.75,.622),.95,rot=2.6); jar(m['frost'],m['gold'],(x-side*1.62,-.35,0),.5,.36,.82)
    branch(m['leaf'],m['stem'],(x-side*.9,1.4,0),.3,3 if side>0 else 0,8,2.9,.85,4); branch(m['leaf2'],m['stem'],(x+side*.9,1.5,0),.28,0 if side>0 else 3,8,2.7,.75,9)
    petals(m['rose'],7,(x-2.2,x+1.2,-1.4,-.5),2,.02,(.1,.17)); stage(w,h,x,side,'#f3efe4')
def makeup(w,h,side=1):
    m=M(); x=side*2.5; ground('#ecd3d2','#e2bcbf',x,side,m); berry=mat('be','#8f2f3f',.35,coat=.4); nude=mat('nu','#b9695f',.38,coat=.4); coral=mat('co','#c4524d',.36,coat=.4)
    cyl(1.15,.3,mat('p','#f4e4df',.6),(x,.4,0),.03); lipstick(m['forest'],m['gold'],berry,(x-side*.55,.1,.302),1.35); lipstick(m['ivory'],m['gold'],nude,(x+side*.05,.35,.302),1.35,.44); lipstick(m['forest'],m['gold'],coral,(x+side*.6,.05,.302),1.35,.3)
    for k,(c,px,py,r) in enumerate([('#d9a08f',1.55,.1,.5),('#c98379',-1.65,-.25,.46)]):
        lathe('cp',rounded(r,.13,.02),m['gold'],(x+side*px,py,0),128); lathe('pw',rounded(r*.88,.03,.01,z=.12),mat('pw%d'%k,c,.85,bump=.15,scale=60),(x+side*px,py,0),128)
        lathe('cl',rounded(r,.1,.02),m['forest'],(0,0,0),128); o=bpy.context.collection.objects[-1]; o.location=(x+side*px,py+r*1.02,.13+r*.96); o.rotation_euler=(1.35,0,0)
        lathe('mi',rounded(r*.86,.01,.004),mat('mir%d'%k,'#ffffff',.02,1),(0,0,0),128); q=bpy.context.collection.objects[-1]; q.location=(x+side*px,py+r*1.02-.012,.13+r*.96); q.rotation_euler=(1.35,0,0)
    petals(mat('pt','#e7b3b9',.45,sss=.1),16,(x-2.4,x+2,-1.6,-.5),5,.02,(.1,.2)); sphere(.17,m['gold'],(x+side*1.15,-.55,.17)); stage(w,h,x,side,'#f6e6e2')
def fragrance(w,h,side=1):
    m=M(); x=side*2.5; ground('#0d3f2b','#0a3323',x,side,m); pod=mat('pd','#0f4a33',.35,coat=.5)
    cyl(1.25,.3,pod,(x,.35,0),.03); cyl(.7,.75,pod,(x+side*1.5,.95,0),.03); perfume(m['glass'],m['amber'],m['gold'],(x-side*.3,.1,.302),1.45,rot=.18*side); perfume(m['glass'],m['green'],m['gold'],(x+side*1.5,.95,.752),.95,rot=-.2*side)
    sphere(.24,m['gold'],(x+side*.75,-.2,.542)); branch(m['leaf'],m['stem'],(x-side*1.1,1.4,0),.34,3 if side>0 else 0,8,2.9,.85,14)
    petals(m['rose'],9,(x-2,x+1.6,-1.5,-.6),8,.02,(.1,.18)); stage(w,h,x,side,'#8fae9c',True)
def haircare(w,h,side=1):
    m=M(); x=side*2.5; ground('#dfe6d9','#cbd8c6',x,side,m); wood=m['stone']
    pump(m['ivory'],m['gold'],(x-side*.55,.3,0),1.35,rot=.3 if side<0 else 2.8); pump(m['forest'],m['gold'],(x+side*.5,.6,0),1.5,rot=.3 if side<0 else 2.8); tube(m['rose'],m['gold'],(x+side*1.5,.35,0),1.25); dropper(m['glass'],m['gold'],m['amber'],(x-side*1.6,-.1,0),1)
    jar(m['frost'],m['gold'],(x+side*.45,-.75,0),.5,.34,.68)
    branch(m['leaf'],m['stem'],(x-side*1.3,1.5,0),.3,3 if side>0 else 0,9,3,.85,22); branch(m['leaf2'],m['stem'],(x+side*1.1,1.6,0),.22,0 if side>0 else 3,9,3,.75,5); stage(w,h,x,side,'#eef2ea')
def personal(w,h,side=1):
    m=M(); x=side*2.5; ground('#f0eadc','#e6dcc6',x,side,m); towel=mat('tw','#faf7ef',.95,bump=.9,scale=70); soap=mat('sp','#dfe7d8',.45,sss=.3); soap2=mat('sq','#e6c0c2',.45,sss=.3)
    for i in range(3): box((1.7-.06*i,1.1,.27),towel,(x-side*.2,.6,.15+.29*i),(0,0,.03*i),.12)
    box((.75,.48,.24),soap,(x-side*.35,.4,1.0),(0,0,.25),.08); pump(m['ivory'],m['gold'],(x+side*1.25,.4,0),1.35,rot=.3 if side<0 else 2.8); tube(m['sage'],m['gold'],(x+side*2.05,.1,0),1.05); box((.72,.46,.22),soap2,(x-side*1.6,-.4,.12),(0,0,-.35),.08)
    jar(m['frost'],m['gold'],(x+side*.45,-.65,0),.5,.34,.7); branch(m['leaf2'],m['stem'],(x+side*.4,1.6,0),.25,0 if side>0 else 3,8,2.9,.8,31); stage(w,h,x,side,'#f4efe3')
def wellness(w,h,side=1):
    m=M(); x=side*2.5; ground('#d8dfcf','#c7d3c2',x,side,m); st=mat('sb','#4a514b',.55,bump=.15); wax=mat('wx','#f6efdf',.6,sss=.5)
    for i,(a,b,c) in enumerate([(.62,.5,.17),(.48,.4,.14),(.34,.3,.12)]):
        o=sphere(1,st,(x+side*1.25,.2,.17+[0,.3,.55][i])); o.scale=(a,b,c)
    lathe('cd',rounded(.42,.7,.03),m['glass'],(x-side*.35,.15,0),128); lathe('cw',rounded(.37,.5,.02,z=.05),wax,(x-side*.35,.15,0),128); bpy.ops.mesh.primitive_cylinder_add(radius=.012,depth=.14,location=(x-side*.35,.15,.6)); bpy.context.object.data.materials.append(m['stem'])
    fl=bpy.data.materials.new('fl'); fl.use_nodes=True; b=next(n for n in fl.node_tree.nodes if n.type=='BSDF_PRINCIPLED'); b.inputs['Emission Color'].default_value=rgb('#ffb45a'); b.inputs['Emission Strength'].default_value=9
    lathe('f',[(1e-4,0),(.035,.05),(.045,.1),(.03,.17),(.012,.24),(1e-4,.28)],fl,(x-side*.35,.15,.67),32)
    dropper(m['green'],m['gold'],m['amber'],(x+side*.35,.55,0),1.35); jar(m['ivory'],m['gold'],(x-side*1.55,-.2,0),.5,.4,.85); branch(m['leaf'],m['stem'],(x-side*1,1.4,0),.32,3 if side>0 else 0,9,3,.85,41); branch(m['leaf2'],m['stem'],(x+side*.9,1.6,0),.3,0 if side>0 else 3,9,3.1,.85,6); stage(w,h,x,side,'#e9efe5')
def premium(w,h,side=1):
    m=M(); x=side*2.5; ground('#123b2a','#c9a77e',x,side,m,3.1,2.2); mar=mat('mb','#efe9dd',.18,coat=.6)
    box((2.3,1.5,.3),mar,(x,.4,.15),(0,0,0),.02); box((1.1,.9,.75),mar,(x+side*.75,.75,.675),(0,0,0),.02)
    jar(m['forest'],m['gold'],(x+side*.75,.7,1.052),.5,.42,.95); dropper(m['green'],m['gold'],m['amber'],(x-side*.6,.2,.302),1.3); perfume(m['glass'],m['amber'],m['gold'],(x+side*1.75,.1,0),1.05,rot=-.2*side); sphere(.2,m['gold'],(x+side*.05,-.12,.502)); sphere(.13,m['gold'],(x-side*1.4,-.4,.13))
    stage(w,h,x,side,'#9db5a6',True)
def gifts(w,h,side=1):
    m=M(); x=side*2.5; ground('#efe6d6','#e3d3b8',x,side,m)
    def gift(sz,c,r,p,a=0):
        px,py,pz=p; box(sz,c,(px,py,pz+sz[2]/2),(0,0,a),.02); box((sz[0]+.012,.16,sz[2]+.012),r,(px,py,pz+sz[2]/2),(0,0,a),.004); box((.16,sz[1]+.012,sz[2]+.012),r,(px,py,pz+sz[2]/2),(0,0,a),.004)
        for q in (-1,1):
            bpy.ops.mesh.primitive_torus_add(major_radius=.19,minor_radius=.05,location=(px+q*.17,py,pz+sz[2]+.1),rotation=(math.pi/2,q*.5,a)); o=bpy.context.object; o.scale=(1,.62,1.9); smooth(o); o.data.materials.append(r)
        sphere(.075,r,(px,py,pz+sz[2]+.07))
    rib=mat('rb','#d8b98c',.35,.6); rr=mat('r2',IVORY,.4); gift((1.5,1.2,.85),m['forest'],rib,(x-side*.2,.5,0),.12); gift((1,.85,.6),mat('gb','#e7c3c6',.5),rr,(x-side*.1,.45,.86),-.15); gift((.95,.85,.7),m['ivory'],rib,(x+side*1.45,.25,0),-.2)
    perfume(m['glass'],m['amber'],m['gold'],(x-side*1.5,-.1,0),.95,rot=.2); jar(m['ivory'],m['gold'],(x+side*.65,-.75,0),.5,.36,.62)
    for i,(a,b,r) in enumerate([(-1.0,-1.1,.11),(2.2,-.4,.15),(.1,-1.2,.08)]): sphere(r,m['gold'],(x+side*a,b,r))
    branch(m['leaf'],m['stem'],(x+side*.9,1.5,0),.25,0 if side>0 else 3,8,2.7,.8,17); stage(w,h,x,side,'#f5eee1')
def season(w,h,side=1):
    m=M(); x=side*2.5; ground('#0b3a28','#114a34',x,side,m,3.6,2.8); lat=m['gold']
    for px,s_ in ((-.9,1.15),(.95,.85)):
        X=x+side*px
        for a,b in ((.5,.08),(.42,.05)): box((a*1.9*s_,a*1.9*s_,b),lat,(X,.4,.04 if b==.08 else 1.36*s_),(0,0,.25),.01)
        for q in ((-1,-1),(1,-1),(1,1),(-1,1)):
            r=.38*s_; c_,s2=math.cos(.25),math.sin(.25); box((.05,.05,1.3*s_),lat,(X+(q[0]*c_-q[1]*s2)*r,.4+(q[0]*s2+q[1]*c_)*r,.7*s_),(0,0,.25),.008)
        lathe('dm',[(a*s_,b*s_) for a,b in [(.42,1.38),(.4,1.5),(.3,1.68),(.14,1.8),(.05,1.86),(.03,1.98),(1e-4,2.0)]],lat,(X,.4,0),64)
        cyl(.17*s_,.5*s_,mat('wx%f'%px,'#f6e7c8',.6,sss=.5),(X,.4,.08),.02); l=bpy.data.lights.new('p','POINT'); l.energy=55*s_; l.color=(1,.62,.28); l.shadow_soft_size=.08; o=bpy.data.objects.new('p',l); o.location=(X,.35,.8*s_); bpy.context.collection.objects.link(o)
    perfume(m['glass'],m['amber'],m['gold'],(x+side*.1,-.35,0),1,rot=.1); jar(m['ivory'],m['gold'],(x+side*1.75,-.55,0),.5,.38,.72)
    for a,b,r in ((-1.8,-.7,.12),(.75,-1,.09),(2.35,-.1,.14)): sphere(r,m['gold'],(x+side*a,b,r))
    stage(w,h,x,side,'#6f9582',True)
def routine(w,h,side=1):
    m=M(); x=side*2.5; ground('#f1ebdf','#eadfcb',x,side,m)
    for i,(hh,px) in enumerate([(.2,-1.65),(.5,-.55),(.8,.55),(1.1,1.65)]): cyl(.52,hh,m['stone'],(x+px*side,.4,0),.025)
    tube(m['sage'],m['gold'],(x-side*1.65,.4,.202),.95); dropper(m['glass'],m['gold'],m['amber'],(x-side*.55,.4,.502),.95); jar(m['ivory'],m['gold'],(x+side*.55,.4,.802),.5,.42,.78); pump(m['forest'],m['gold'],(x+side*1.65,.4,1.102),.78,rot=2.6)
    petals(m['rose'],6,(x-2,x+2,-1.3,-.6),12,.02,(.1,.16)); stage(w,h,x,side,'#f5f0e5')
def sun(w,h,side=1):
    m=M(); x=side*2.5; ground('#f3e3c4','#efd3a2',x,side,m,3.2,3.2); cyl(1.2,.34,m['stone'],(x,.35,0),.03)
    tube(mat('sy','#f2c879',.4,coat=.2),m['ivory'],(x-side*.45,.15,.342),1.2); pump(m['ivory'],m['gold'],(x+side*.55,.3,.342),1.05,rot=2.6 if side>0 else .4); sphere(.3,m['rose'],(x+side*1.6,-.1,.3)); sphere(.18,m['gold'],(x-side*1.55,-.45,.18))
    lathe('sh',[(1e-4,.0),(.5,.02),(.52,.05),(.4,.12),(.2,.17),(1e-4,.18)],mat('shl','#f8efe0',.5,sss=.2),(x+side*1.1,-.75,0),20)
    branch(m['leaf'],m['stem'],(x-side*.9,1.5,0),.42,3 if side>0 else 0,10,3.1,.95,51); branch(m['leaf'],m['stem'],(x+side*1.2,1.6,0),.3,0 if side>0 else 3,9,2.9,.85,52); stage(w,h,x,side,'#fdf3df','' or False,'#ffe2b0')
def men(w,h,side=1):
    m=M(); x=side*2.5; ground('#26463a','#1b382d',x,side,m); slate=mat('sl','#2a2f2c',.6,bump=.3,scale=12); black=mat('bk','#151917',.3,coat=.4)
    box((2.5,1.4,.22),slate,(x,.35,.11),(0,0,0),.02); pump(black,m['gold'],(x-side*.7,.35,.222),1.15,rot=2.6 if side>0 else .4); tube(m['sage'],black,(x+side*.05,.5,.222),1.1); jar(black,m['gold'],(x+side*.75,.1,.222),.5,.4,.85); perfume(m['glass'],m['green'],black,(x+side*1.75,.25,0),1.05,rot=-.2*side)
    dropper(m['amber'],black,m['amber'],(x-side*1.65,0,0),.95); stage(w,h,x,side,'#a9bdb1',True)
def brushes(w,h,side=1):
    m=M(); x=side*2.5; ground('#f1e1dd','#e6cbc8',x,side,m); lathe('cup',[(1e-4,0),(.42,0),(.45,.04),(.48,.95),(.45,.95),(.42,.08),(1e-4,.08)],m['forest'],(x,.3,0),128); hair=mat('hr','#5a3a32',.8,bump=.9,scale=90); tip=mat('tp','#c98b86',.85,bump=.9,scale=90)
    random.seed(4)
    for i in range(7):
        a=i/7*6.28; lean=.16+.1*(i%3); d=Vector((math.sin(lean)*math.cos(a),math.sin(lean)*math.sin(a)*.6,math.cos(lean))).normalized(); q=d.to_track_quat('Z','Y').to_euler(); L=1.45+.25*(i%3); r=.1+.05*(i%3); base=Vector((x+.12*math.cos(a),.3+.12*math.sin(a),.12))
        for prof,mm in (([(1e-4,0),(.03,0),(.045,L*.6),(.05,L*.8)],m['ivory']),([(.05,L*.8),(r*.75,L),(1e-4,L)],m['gold']),([(r*.72,L-.01),(r*1.15,L+.22),(r*.9,L+.42),(r*.4,L+.52),(1e-4,L+.54)],hair if i%2 else tip)):
            o=lathe('br',prof,mm,base,48); o.rotation_euler=q
    lathe('cp',rounded(.55,.13,.02),m['gold'],(x+side*1.4,-.05,0),128); lathe('pw',rounded(.48,.03,.01,z=.12),mat('pwx','#d9a08f',.85,bump=.15,scale=60),(x+side*1.4,-.05,0),128); lipstick(m['forest'],m['gold'],mat('be2','#8f2f3f',.35,coat=.4),(x-side*1.15,.1,0),1.2); lipstick(m['ivory'],m['gold'],mat('nu2','#b9695f',.38,coat=.4),(x-side*1.65,-.2,0),1.05,.3)
    petals(mat('pt','#e7b3b9',.45,sss=.1),10,(x-2.2,x+2,-1.5,-.6),7,.02,(.1,.18)); stage(w,h,x,side,'#f8ebe7')
def glasswall(w,h,side=1):
    """Overlapping panes of glass with light behind them: a ground for words."""
    s=bpy.context.scene; sweep(wall('#c7d3c2',.6)); g=mat('pg','#eaf3ec',.12,trans=1,ior=1.18); f=mat('pf','#f4efe2',.3,trans=1,ior=1.15)
    for i,(px,pz,a,b,r,mm) in enumerate([(-3.2,1.6,2.4,3.2,.25,g),(-1.2,1.2,2.2,2.3,-.18,f),(1.4,1.7,2.6,3.4,.12,g),(3.4,1.2,2.2,2.4,-.25,f)]): pane(mm,(a,b),(px,.2+.35*(i%2),pz),(0,0,r),.09)
    sphere(.55,mat('s1',ROSE,.4),(-2.2,2.2,.9)); sphere(.8,mat('s2',CHAMPAGNE,.35),(.4,2.6,1.6)); sphere(.5,mat('s3',FOREST,.3,coat=.6),(2.6,2,.7)); sphere(.35,mat('s4',IVORY,.4),(3.9,1.8,2.1))
    area((-5,-4,6),(0,0,1),2.5,800,'#fff1dc'); area((5,4,4),(0,0,1),3,500,'#ffffff'); world('#eef2ea',.5); bpy.context.scene.view_settings.exposure=.3; camera((0,-13,2),(0,0,1.45),46 if w>h else 70,5,(0,0,1.3))
def silk(w,h,side=1,c=IVORY,back='#ffffff'):
    """Folds of cloth: a quiet texture that carries no thing and no word."""
    bpy.ops.mesh.primitive_grid_add(x_subdivisions=420,y_subdivisions=300,size=1); o=bpy.context.object; o.scale=(16,11,1); bpy.ops.object.transform_apply(scale=True)
    for v in o.data.vertices:
        x,y=v.co.x,v.co.y; q=x*.55+y*.9+.9*math.sin(x*.42+y*.2)+.5*math.sin(y*.8-x*.3); v.co.z=.42*math.sin(q)+.16*math.sin(q*2.1+x*.4)+.05*math.sin(q*4.3+y)
    smooth(o); o.data.materials.append(mat('si',c,.38,coat=.15)); area((-7,3,3.4),(0,0,0),3,900,'#fff3e2'); area((6,-5,6),(0,0,0),5,150); world(back,.28); bpy.context.scene.view_settings.exposure=.5 if back in ('#ffffff','#fff1ee','#f2f7ef') else .1; camera((0,-3,9),(0,0,0),50)
def silk_forest(w,h,side=1): silk(w,h,side,'#0c4a32','#9fc0af')
def silk_rose(w,h,side=1): silk(w,h,side,ROSE,'#fff1ee')
def silk_sage(w,h,side=1): silk(w,h,side,SAGE,'#f2f7ef')
if __name__=='__main__':
    n,w,h,smp,out=sys.argv[1],int(sys.argv[2]),int(sys.argv[3]),int(sys.argv[4]),sys.argv[5]
    side=int(sys.argv[6]) if len(sys.argv)>6 else 1
    s=reset(w,h,smp)
    if len(sys.argv)>7: s.render.threads_mode='FIXED'; s.render.threads=int(sys.argv[7])
    globals()[n](w,h,side); render(out)
