"""Original still lifes in LAVKOO's colours, modelled and rendered here with Blender. No outside picture, model or logo is used."""
import bpy, math, sys, random
from mathutils import Vector
def rgb(h):
    h=h.lstrip('#'); c=[int(h[i:i+2],16)/255 for i in (0,2,4)]
    return tuple((x/12.92 if x<=.04045 else ((x+.055)/1.055)**2.4) for x in c)+(1,)
FOREST,IVORY,CHAMPAGNE,SAGE,ROSE='#053522','#F7F4EA','#C9A77E','#C7D3C2','#D9A3AD'
def reset(w,h,samples=96):
    bpy.ops.wm.read_factory_settings(use_empty=True)
    s=bpy.context.scene; s.render.engine='CYCLES'; s.cycles.device='CPU'; s.cycles.samples=samples
    s.cycles.use_denoising=True; s.cycles.adaptive_threshold=.02; s.render.resolution_x=w; s.render.resolution_y=h
    s.cycles.max_bounces=10; s.cycles.transmission_bounces=10; s.cycles.glossy_bounces=4; s.cycles.caustics_refractive=False; s.cycles.caustics_reflective=False
    s.view_settings.view_transform='AgX'; s.view_settings.look='AgX - Medium High Contrast'
    s.render.image_settings.file_format='PNG'
    return s
def mat(name,color,rough=.5,metal=0,trans=0,ior=1.45,coat=0,sss=0,bump=0,scale=40):
    m=bpy.data.materials.new(name); m.use_nodes=True; b=next(n for n in m.node_tree.nodes if n.type=='BSDF_PRINCIPLED')
    b.inputs['Base Color'].default_value=rgb(color); b.inputs['Roughness'].default_value=rough; b.inputs['Metallic'].default_value=metal
    b.inputs['IOR'].default_value=ior; b.inputs['Transmission Weight'].default_value=trans; b.inputs['Coat Weight'].default_value=coat
    if sss: b.inputs['Subsurface Weight'].default_value=sss; b.inputs['Subsurface Radius'].default_value=(.1,.06,.04)
    if bump:
        t=m.node_tree; n=t.nodes.new('ShaderNodeTexNoise'); n.inputs['Scale'].default_value=scale; n.inputs['Detail'].default_value=8
        k=t.nodes.new('ShaderNodeBump'); k.inputs['Strength'].default_value=bump; k.inputs['Distance'].default_value=.02
        t.links.new(n.outputs[0],k.inputs['Height']); t.links.new(k.outputs[0],b.inputs['Normal'])
    return m
def smooth(o,angle=.6):
    for p in o.data.polygons: p.use_smooth=True
    return o
def lathe(name,profile,m,loc=(0,0,0),seg=96):
    """A body turned from a profile of (radius, height); neighbouring doubles keep an edge crisp."""
    v=[];f=[]; n=len(profile)
    for i in range(seg):
        a=2*math.pi*i/seg
        for r,z in profile: v.append((r*math.cos(a),r*math.sin(a),z))
    for i in range(seg):
        for j in range(n-1):
            a,b=i*n+j,((i+1)%seg)*n+j; f.append((a,b,b+1,a+1))
    me=bpy.data.meshes.new(name); me.from_pydata(v,[],f); me.update(); o=bpy.data.objects.new(name,me); bpy.context.collection.objects.link(o)
    w=o.modifiers.new('w','WELD'); w.merge_threshold=1e-5
    smooth(o); o.location=loc; o.data.materials.append(m); return o
def rounded(r,h,c=.02,z=0,inner=None):
    p=[(1e-4,z),(r-c,z)]
    p+=[(r-c+c*math.sin(t*math.pi/12),z+c-c*math.cos(t*math.pi/12)) for t in range(1,7)]
    p+=[(r-c+c*math.cos(t*math.pi/12),z+h-c+c*math.sin(t*math.pi/12)) for t in range(0,7)]
    return p+[(1e-4,z+h)]
def cyl(r,h,m,loc=(0,0,0),c=.02): return lathe('c',rounded(r,h,c),m,loc,128)
def box(size,m,loc=(0,0,0),rot=(0,0,0),bevel=.02):
    bpy.ops.mesh.primitive_cube_add(size=1,location=loc,rotation=rot); o=bpy.context.object; o.scale=size
    bpy.ops.object.transform_apply(location=False,rotation=False,scale=True)
    b=o.modifiers.new('b','BEVEL'); b.width=bevel; b.segments=5; smooth(o); o.data.materials.append(m); return o
def area(loc,to,size,power,color='#ffffff',shape='RECTANGLE',size_y=None):
    l=bpy.data.lights.new('a','AREA'); l.energy=power; l.color=rgb(color)[:3]; l.shape=shape; l.size=size
    if shape=='RECTANGLE': l.size_y=size_y or size
    o=bpy.data.objects.new('a',l); o.location=loc; o.rotation_euler=(Vector(to)-Vector(loc)).to_track_quat('-Z','Y').to_euler(); bpy.context.collection.objects.link(o); return o
def world(color,strength):
    w=bpy.data.worlds.new('w'); bpy.context.scene.world=w; w.use_nodes=True; b=w.node_tree.nodes.get('Background') or w.node_tree.nodes.new('ShaderNodeBackground')
    b.inputs[0].default_value=rgb(color); b.inputs[1].default_value=strength
def camera(loc,to,lens=70,fstop=None,focus=None,shift=(0,0)):
    c=bpy.data.cameras.new('c'); c.lens=lens; c.shift_x,c.shift_y=shift; o=bpy.data.objects.new('c',c); o.location=loc
    o.rotation_euler=(Vector(to)-Vector(loc)).to_track_quat('-Z','Y').to_euler(); bpy.context.collection.objects.link(o); bpy.context.scene.camera=o
    if fstop: c.dof.use_dof=True; c.dof.aperture_fstop=fstop; c.dof.focus_distance=(Vector(focus or to)-Vector(loc)).length
    return o
def sweep(m,width=40,depth=14,height=14,back=5,r=2.2):
    pts=[(-depth,0)]+[(back-r+r*math.sin(t*math.pi/32),r-r*math.cos(t*math.pi/32)) for t in range(17)]+[(back,height)]
    v=[(x,y,z) for y,z in pts for x in (-width/2,width/2)]; f=[(2*i,2*i+1,2*i+3,2*i+2) for i in range(len(pts)-1)]
    me=bpy.data.meshes.new('s'); me.from_pydata(v,[],f); me.update(); o=bpy.data.objects.new('s',me); bpy.context.collection.objects.link(o); smooth(o); o.data.materials.append(m); return o
# ---- things of the vanity ----
def jar(m,lid,loc,r=.5,h=.42,s=1):
    a=lathe('jar',rounded(r*s,h*s,.07*s),m,loc,128); b=lathe('lid',rounded(r*1.02*s,.24*s,.025*s,z=(h+.015)*s),lid,loc,128); return a,b
def dropper(glass,cap,liquid,loc,s=1,r=.3,h=.95):
    out=[(1e-4,0),(r-.05,0),(r-.015,.015),(r,.05),(r,h-.12),(r-.03,h-.05),(r-.12,h),(.13,h+.03),(.13,h+.12)]
    inn=[(.10,h+.12),(.10,h),(r-.13,h-.04),(r-.05,h-.1),(r-.035,h-.14),(r-.035,.09),(r-.07,.05),(1e-4,.05)]
    sc=lambda p:[(a*s,b*s) for a,b in p]
    lathe('g',sc(out+inn),glass,loc,128)
    lathe('l',sc([(1e-4,.052),(r-.072,.052),(r-.037,.092),(r-.037,h*.62),(1e-4,h*.62)]),liquid,loc,96)
    lathe('cap',sc(rounded(.165,.3,.015,z=h+.09)),cap,loc,96)
    rub=mat('rub','#efe9dc',.45); lathe('bulb',sc([(.11,h+.39),(.105,h+.5),(.1,h+.62),(.07,h+.7),(.03,h+.725),(1e-4,h+.73)]),rub,loc,64)
def perfume(glass,liquid,cap,loc,s=1,w=.75,h=.85,d=.32,rot=0):
    import mathutils
    x,y,z=loc
    box((w*s,d*s,h*s),glass,(x,y,z+h*s/2),(0,0,rot),.05*s); box(((w-.13)*s,(d-.13)*s,(h*.7)*s),liquid,(x,y,z+(.075+h*.35)*s),(0,0,rot),.03*s)
    lathe('n',[(a*s,b*s) for a,b in rounded(.1,.1,.01,z=h)],cap,loc,64); lathe('cap',[(a*s,b*s) for a,b in rounded(.17,.34,.02,z=h+.07)],cap,loc,96)
def lipstick(case,inner,bullet,loc,s=1,up=.36):
    lathe('c',[(a*s,b*s) for a,b in rounded(.15,.5,.012)],case,loc,96); lathe('i',[(a*s,b*s) for a,b in rounded(.125,.2,.008,z=.5)],inner,loc,96)
    r=.1; seg=64; v=[];f=[]; top=.68+up
    rings=[(r,.68),(r,top-.12)]
    n=0
    for k in range(9): 
        t=k/8; rings.append((r*math.cos(t*math.pi/2*.96),top-.12+.12*math.sin(t*math.pi/2)))
    for rr,z in rings:
        for i in range(seg):
            a=2*math.pi*i/seg; x=rr*math.cos(a); y=rr*math.sin(a); cut=top-.16+(x+r)*.95
            v.append((x*s,y*s,min(z,cut)*s))
    for j in range(len(rings)-1):
        for i in range(seg): f.append((j*seg+i,j*seg+(i+1)%seg,(j+1)*seg+(i+1)%seg,(j+1)*seg+i))
    f.append(tuple((len(rings)-1)*seg+i for i in range(seg)))
    me=bpy.data.meshes.new('b'); me.from_pydata(v,[],f); me.update(); o=bpy.data.objects.new('b',me); bpy.context.collection.objects.link(o); smooth(o); o.location=loc; o.data.materials.append(bullet)
def tube(m,cap,loc,s=1,rot=0,w=.34,h=1.25):
    seg=64;rows=28;v=[];f=[]
    for j in range(rows+1):
        t=j/rows; k=t**1.6; a=w*(1+.12*k); b=w*(1-k)+.012
        for i in range(seg):
            q=2*math.pi*i/seg; v.append((a*math.cos(q)*s,b*math.sin(q)*s,(.3+h*t)*s))
    for j in range(rows):
        for i in range(seg): f.append((j*seg+i,j*seg+(i+1)%seg,(j+1)*seg+(i+1)%seg,(j+1)*seg+i))
    f.append(tuple(rows*seg+i for i in range(seg)))
    me=bpy.data.meshes.new('t'); me.from_pydata(v,[],f); me.update(); o=bpy.data.objects.new('t',me); bpy.context.collection.objects.link(o); smooth(o); o.location=loc; o.rotation_euler=(0,0,rot); o.data.materials.append(m)
    lathe('tc',[(a*s,b*s) for a,b in rounded(w*.93,.3,.02)],cap,loc,96)
def pump(m,cap,loc,s=1,r=.34,h=1.2,rot=0):
    lathe('p',[(a*s,b*s) for a,b in rounded(r,h,.09)],m,loc,128); lathe('k',[(a*s,b*s) for a,b in rounded(.13,.16,.012,z=h)],cap,loc,64)
    lathe('st',[(a*s,b*s) for a,b in rounded(.045,.2,.005,z=h+.16)],cap,loc,48); x,y,z=loc
    box((.5*s,.16*s,.07*s),cap,(x+.13*s*math.cos(rot),y+.13*s*math.sin(rot),z+(h+.38)*s),(0,0,rot),.03*s)
def leaf(m,loc,rot,l=1.2,w=.42,bend=.5):
    v=[];f=[];n=24;k=8
    for i in range(n+1):
        t=i/n; hw=w*math.sin(math.pi*t**.8)**.9*.5+.003; z=bend*t*t
        for j in range(k+1):
            u=j/k*2-1; v.append((u*hw,l*t,z+abs(u)*hw*.35))
    for i in range(n):
        for j in range(k): a=i*(k+1)+j; f.append((a,a+1,a+k+2,a+k+1))
    me=bpy.data.meshes.new('lf'); me.from_pydata(v,[],f); me.update(); o=bpy.data.objects.new('lf',me); bpy.context.collection.objects.link(o); smooth(o)
    q=o.modifiers.new('s','SOLIDIFY'); q.thickness=.008; o.location=loc; o.rotation_euler=rot; o.data.materials.append(m); return o
def branch(m,stem,loc,tilt,yaw,n=7,l=2.4,leafsize=.7,seed=1):
    """A twig whose leaves show their faces to the camera. tilt leans it to the right (or left when yaw is past a quarter turn)."""
    from mathutils import Matrix
    random.seed(seed); lean=tilt*(1 if math.cos(yaw)>=0 else -1); d=Vector((math.sin(lean),.06,math.cos(lean))).normalized(); q=d.to_track_quat('Z','Y')
    bpy.ops.mesh.primitive_cylinder_add(radius=.016,depth=l,location=Vector(loc)+d*l/2,rotation=q.to_euler()); bpy.context.object.data.materials.append(stem)
    for i in range(n+1):
        t=i/n; p=Vector(loc)+d*(l*(.22+.78*t)); sz=leafsize*(1.05-.5*t)*random.uniform(.85,1.12); side=1 if i%2 else -1
        a=lean+side*(0 if i==n else random.uniform(.75,1.15)); y=Vector((math.sin(a),random.uniform(-.45,.1),math.cos(a))).normalized()
        nrm=Vector((random.uniform(-.35,.35),-1,random.uniform(.1,.6))); x=y.cross(nrm).normalized(); z=x.cross(y)
        o=leaf(m,p,(0,0,0),sz,sz*.36,.16*sz); o.matrix_world=Matrix.Translation(p)@Matrix((x,y,z)).transposed().to_4x4()
def petals(m,n,area_,seed=3,z=.02,size=(.1,.2)):
    random.seed(seed)
    for _ in range(n):
        x=random.uniform(area_[0],area_[1]); y=random.uniform(area_[2],area_[3]); s=random.uniform(*size)
        leaf(m,(x,y,z),(random.uniform(-.1,.15),random.uniform(-.2,.2),random.uniform(0,6.28)),s*1.3,s*1.15,.25*s)
def sphere(r,m,loc):
    bpy.ops.mesh.primitive_uv_sphere_add(radius=r,location=loc,segments=64,ring_count=32); o=bpy.context.object; smooth(o); o.data.materials.append(m); return o
def pane(m,size,loc,rot=(0,0,0),t=.06): return box((size[0],t,size[1]),m,loc,rot,.028)
def arch(m,w,h,loc,d=.3):
    n=48; pts=[(-w/2,0)]+[(-w/2*math.cos(math.pi*i/n),h-w/2+w/2*math.sin(math.pi*i/n)) for i in range(n+1)]+[(w/2,0)]
    v=[(x,y,z) for y in (0,d) for x,z in pts]; k=len(pts); f=[tuple(range(k)),tuple(reversed(range(k,2*k)))]+[(i,(i+1)%k,(i+1)%k+k,i+k) for i in range(k)]
    me=bpy.data.meshes.new('ar'); me.from_pydata(v,[],f); me.update(); o=bpy.data.objects.new('ar',me); bpy.context.collection.objects.link(o); o.location=loc; b=o.modifiers.new('b','BEVEL'); b.width=.02; b.segments=4; o.data.materials.append(m); return o
def render(path): bpy.context.scene.render.filepath=path; bpy.ops.render.render(write_still=True)
