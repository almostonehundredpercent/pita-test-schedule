(() => {
    'use strict';
    const svg = document.getElementById('buildingModel');
    if (!svg) return;
    const clock = document.getElementById('buildingClock');
    if (clock) {
        const serverEpoch = Number(clock.dataset.serverEpoch);
        const startedAt = performance.now();
        const timeFormat = new Intl.DateTimeFormat('en-PH',{timeZone:'Asia/Manila',hour:'numeric',minute:'2-digit',second:'2-digit',hour12:true});
        const dateFormat = new Intl.DateTimeFormat('en-PH',{timeZone:'Asia/Manila',weekday:'long',month:'short',day:'numeric',year:'numeric'});
        const timeNode = document.getElementById('buildingClockTime');
        const dateNode = document.getElementById('buildingClockDate');
        const tick = () => {
            const now = new Date(serverEpoch + performance.now() - startedAt);
            timeNode.textContent = timeFormat.format(now);
            timeNode.dateTime = now.toISOString();
            dateNode.textContent = dateFormat.format(now);
        };
        tick();
        setInterval(tick,1000);
        document.addEventListener('visibilitychange',()=>{if(!document.hidden)tick();});
    }
    const NS = 'http://www.w3.org/2000/svg';
    const floors = ['Ground floor', 'Second floor', 'Third floor', 'Fourth floor'];
    // The front is +Y. The two wings follow the supplied sketches, back to front.
    const space = (id,name,short,floor,side,y,d,type='Classroom') => ({
        id,name,short,floor,x:side==='left'?8:240,y,w:132,d,type,
        color:({'Classroom':'#347bd5','Laboratory':'#00a6bb','Office':'#c48b29','AVR':'#8c65d3','Library':'#16a17b','Staff space':'#b46d98'})[type],
        side
    });
    const rooms = [
        space('101','Room 101','101',0,'left',8,70),
        space('lab-b','Lab B','LAB B',0,'left',82,74,'Laboratory'),
        space('cashier','Cashier','CASHIER',0,'left',222,90,'Office'),
        space('lab-a','Lab A','LAB A',0,'right',8,148,'Laboratory'),
        space('office','Office','OFFICE',0,'right',160,152,'Office'),
        space('203','Room 203','203',1,'left',8,70),
        space('202','Room 202','202',1,'left',82,74),
        space('201','Room 201','201',1,'left',222,90),
        space('engineering','Engineering Lab','ENG LAB',1,'right',8,70,'Laboratory'),
        space('204','Room 204','204',1,'right',82,74),
        space('205','Room 205','205',1,'right',160,74),
        space('206','Room 206','206',1,'right',238,74),
        space('avr','Audio-Visual Room','AVR',2,'left',8,148,'AVR'),
        space('lounge','Teacher Lounge','TEACHER LOUNGE',2,'left',222,90,'Staff space'),
        space('teacher-cr','Teacher CR','TEACHER CR',2,'right',8,50,'Staff space'),
        space('library','Library','LIBRARY',2,'right',62,150,'Library'),
        space('president','President Office','PRESIDENT',2,'right',216,96,'Office'),
        space('505','Room 505','505',3,'left',8,70),
        space('506','Room 506','506',3,'left',82,74),
        space('so-office','SO Office','SO OFFICE',3,'left',222,90,'Office'),
        space('504','Room 504','504',3,'right',8,70),
        space('503','Room 503','503',3,'right',82,74),
        space('502','Room 502','502',3,'right',160,74),
        space('501','Room 501','501',3,'right',238,74)
    ];
    let angle = -.35, activeFloor = 'all', selected = null, separated = true, topView = false, dragging = null, moved = false;
    let tilt = 33, zoom = 1;
    const clamp = (value,min,max) => Math.min(max,Math.max(min,value));
    let projection = {scale:1,cx:0,cy:0};
    const el = (tag,attrs,text) => {const n=document.createElementNS(NS,tag);Object.entries(attrs||{}).forEach(([k,v])=>n.setAttribute(k,String(v)));if(text)n.textContent=text;return n;};
    const visibleRooms = () => rooms.filter(r=>activeFloor==='all'||r.floor===Number(activeFloor));
    function rawProject(p) {
        const x=p[0]-190,y=p[1]-170,a=topView?0:angle;
        const elevation=tilt*Math.PI/180;
        return [x*Math.cos(a)-y*Math.sin(a),(x*Math.sin(a)+y*Math.cos(a))*(topView?1:Math.sin(elevation))-(topView?0:p[2]*Math.cos(elevation))];
    }
    function project(p) {
        const [x,y]=rawProject(p);
        return [440+(x-projection.cx)*projection.scale,350+(y-projection.cy)*projection.scale];
    }
    function fitView() {
        const maxZ=activeFloor==='all'?3*(separated?225:66)+66:66;
        const minZ=activeFloor==='3'?-66:-8;
        // A fixed enclosing cylinder fits every rotation and allowed tilt. Never
        // refit the camera to the current silhouette: that makes rotation zoom.
        const diameter=2*Math.hypot(206,190);
        const scale=topView?Math.min(720/412,550/380):Math.min(720/diameter,550/Math.hypot(diameter,maxZ-minZ));
        projection={scale:scale*zoom,cx:0,cy:topView?0:-(maxZ+minZ)/2*Math.cos(tilt*Math.PI/180)};
    }
    function render() {
        fitView();
        svg.replaceChildren();
        const shapes=[], labels=[];
        let floorDepth=0;
        const elevation=tilt*Math.PI/180;
        const depth = p => topView?p[2]:((p[0]-190)*Math.sin(angle)+(p[1]-170)*Math.cos(angle))*Math.cos(elevation)+p[2]*Math.sin(elevation);
        function face(points,fill,opacity=1,id=null,stroke='#597899') {
            shapes.push({points,fill,opacity,id,stroke,depth:floorDepth+points.reduce((sum,p)=>sum+depth(p),0)/points.length});
        }
        function box(x,y,z,w,d,h,color,opacity=1,id=null) {
            const a=[x,y,z],b=[x+w,y,z],c=[x+w,y+d,z],e=[x,y+d,z];
            const A=[x,y,z+h],B=[x+w,y,z+h],C=[x+w,y+d,z+h],E=[x,y+d,z+h];
            face([a,b,B,A],color,opacity*.65,id); face([b,c,C,B],color,opacity*.8,id);
            face([c,e,E,C],color,opacity,id); face([e,a,A,E],color,opacity*.75,id);
            face([A,B,C,E],color,opacity*.72,id);
        }
        // The central hallway runs continuously from the entrance to the rear.
        const visibleFloors=activeFloor==='all'?[0,1,2,3]:[Number(activeFloor)];
        visibleFloors.forEach(f=>{
            floorDepth=f*10000;
            const z=activeFloor==='all'?f*(separated?225:66):0;
            // Floor plates leave the stairwell open on the upper levels.
            if(f===0)box(-10,-10,z-8,400,360,8,'#b3c5d9',.95);
            else {
                box(-10,-10,z-8,400,170,8,'#b3c5d9',.95);
                box(-10,218,z-8,400,132,8,'#b3c5d9',.95);
                box(-10,160,z-8,18,58,8,'#b3c5d9',.95);
                box(140,160,z-8,250,58,8,'#b3c5d9',.95);
            }
            if(f===0) {
                face([[144,-8,z+1],[236,-8,z+1],[236,348,z+1],[144,348,z+1]],'#e7edf3',1);
                labels.push({p:[190,40,z+2],text:'HALLWAY',small:true});
            } else {
                face([[144,-8,z+1],[236,-8,z+1],[236,320,z+1],[144,320,z+1]],'#e7edf3',1);
                labels.push({p:[190,40,z+2],text:'HALLWAY',small:true});
                face([[0,318,z+1],[380,318,z+1],[380,346,z+1],[0,346,z+1]],'#dae5ee',1);
                // Front balcony rail with an opening at the central hallway.
                [0,236].forEach(x=>box(x,345,z+2,144,2,18,'#607b96',.7));
                labels.push({p:[74,336,z+3],text:'BALCONY',small:true});
                labels.push({p:[306,336,z+3],text:'BALCONY',small:true});
            }
            [[0,0],[374,0],[0,312],[374,312]].forEach(([x,y])=>box(x,y,z,6,6,50,'#7891ac',.75));
            // L-shaped stairs from the sketch: across the rear, turn on a
            // square landing, then continue toward the front of the wing.
            const stairBase=f===3?z-66:z;
            for(let i=0;i<8;i++) {
                box(10+i*10,160,stairBase+2,10,18,4+i*4,'#8b9fb4',1);
                box(96,178+i*5,stairBase+2,42,5,36+i*4,'#9db0c3',1);
            }
            box(90,160,stairBase+30,48,18,6,'#b8c9d9',1);
            labels.push({p:[70,193,z+58],text:'STAIRS',small:true});
            visibleRooms().filter(r=>r.floor===f).forEach(r=>{
                const chosen=selected===r.id;
                box(r.x,r.y,z+2,r.w,r.d,44,r.color,chosen ? 0.85 : 0.35,r.id);
                face([[r.x,r.y,z+3],[r.x+r.w,r.y,z+3],[r.x+r.w,r.y+r.d,z+3],[r.x,r.y+r.d,z+3]],r.color,chosen ? 0.8 : 0.35,r.id);
                // Hall-facing door marker, also visible in the overhead plan.
                const doorX=r.side==='left'?r.x+r.w-2:r.x;
                box(doorX,r.y+r.d*.55,z+(topView?47:3),2,15,23,'#f5e1b1',.95,r.id);
                labels.push({p:[r.x+r.w/2,r.y+r.d/2,z+47],text:r.short,id:r.id,color:r.color});
            });
            if(activeFloor==='all')labels.push({node:el('text',{x:16,y:project([0,170,z+25])[1],'font-size':13,'font-weight':700,fill:'#64809f'},f===0?'GROUND':`${f+1} / FLOOR`)});
        });
        shapes.sort((a,b)=>a.depth-b.depth).forEach(s=>{
            const n=el('polygon',{points:s.points.map(p=>project(p).join(',')).join(' '),fill:s.fill,'fill-opacity':s.opacity,stroke:s.stroke,'stroke-width':.65,'stroke-opacity':.5});
            if(s.id){n.dataset.room=s.id;n.style.cursor='pointer';}svg.append(n);
        });
        labels.forEach(l=>{
            if(l.node){svg.append(l.node);return;}
            if(activeFloor==='all'&&l.id!==selected)return;
            const [x,y]=project(l.p),g=el('g',l.id?{'data-room':l.id}:{});
            const width=l.text.length*(l.small?7:9)+18;
            g.append(el('rect',{x:x-width/2,y:y-17,width,height:28,rx:5,fill:l.small?'#e5edf5':'#ffffff','fill-opacity':.96,stroke:l.color||'#b3c5d9','stroke-width':selected===l.id?2:1}));
            g.append(el('text',{x,y:y+2,'text-anchor':'middle',fill:l.small?'#395674':'#153755','font-size':l.small?12:15,'font-weight':700},l.text));
            if(l.id)g.style.cursor='pointer';svg.append(g);
        });
        document.getElementById('buildingViewLabel').textContent=activeFloor==='all'?`Four floors · ${rooms.length} spaces`:`${floors[Number(activeFloor)]} · ${visibleRooms().length} spaces${topView?' · Top view':''}`;
        document.getElementById('buildingPlan').setAttribute('aria-pressed',String(topView));
        document.getElementById('buildingLeft').disabled=topView;
        document.getElementById('buildingRight').disabled=topView;
        document.getElementById('buildingTilt').disabled=topView;
        document.getElementById('buildingTilt').value=String(Math.round(tilt));
        document.getElementById('buildingTiltValue').textContent=topView?'Top':`${Math.round(tilt)}°`;
        document.getElementById('buildingZoomValue').textContent=`${Math.round(zoom*100)}%`;
        document.getElementById('buildingZoomIn').disabled=zoom>=2.5;
        document.getElementById('buildingZoomOut').disabled=zoom<=.65;
        svg.setAttribute('aria-label',`${topView?'Floor plan':'Four-storey building model'} based on the supplied layout. ${topView?'Front entrance is at the bottom.':'Drag sideways to rotate and vertically to tilt.'} Select rooms using the room list.`);
        document.querySelectorAll('[data-room-button]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.roomButton===selected)));
    }
    function selectRoom(id) {
        const r=rooms.find(r=>r.id===id);if(!r)return;selected=id;
        document.getElementById('buildingDetailFloor').textContent=floors[r.floor].toUpperCase();
        document.getElementById('buildingDetailTitle').textContent=r.name;
        document.getElementById('buildingDetailText').textContent=`${r.type} in the ${r.side} wing, off the central hallway.`;
        document.getElementById('buildingDetailNote').textContent='Position follows the supplied sketch; dimensions are approximate. Class schedules are not connected yet.';
        render();
    }
    function roomList() {
        const list=document.getElementById('buildingRoomList');list.replaceChildren();
        const panel=list.closest('.building-room-panel');
        panel.hidden=activeFloor==='all';
        if(activeFloor==='all')return;
        floors.forEach((name,f)=>{
            if(activeFloor!=='all'&&f!==Number(activeFloor))return;
            const group=document.createElement('section');group.className='building-room-group';
            const title=document.createElement('h3');title.textContent=name;group.append(title);
            const buttons=document.createElement('div');buttons.className='building-room-buttons';
            rooms.filter(r=>r.floor===f).forEach(r=>{const b=document.createElement('button');b.type='button';b.textContent=r.short;b.setAttribute('aria-label',r.name);b.dataset.roomButton=r.id;b.style.setProperty('--room-color',r.color);b.addEventListener('click',()=>selectRoom(r.id));buttons.append(b);});group.append(buttons);list.append(group);
        });
    }
    function changeFloor(floor) {
        activeFloor=floor;selected=null;if(floor==='all')topView=false;
        document.querySelectorAll('[data-floor]').forEach(t=>t.setAttribute('aria-pressed',String(t.dataset.floor===floor)));
        document.getElementById('buildingDetailFloor').textContent=floor==='all'?'THE BUILDING':floors[Number(floor)].toUpperCase();
        document.getElementById('buildingDetailTitle').textContent='Choose a room to explore';
        document.getElementById('buildingDetailText').textContent='The front balconies face the entrance. Rooms sit on either side of the central hallway.';
        document.getElementById('buildingDetailNote').textContent='Based on your sketches, with approximate dimensions. This preview does not show live classes.';
        document.getElementById('buildingExplode').disabled=activeFloor!=='all';roomList();render();
    }
    document.querySelectorAll('[data-floor]').forEach(b=>b.addEventListener('click',()=>changeFloor(b.dataset.floor)));
    document.getElementById('buildingPlan').addEventListener('click',()=>{topView=!topView;if(topView&&activeFloor==='all')changeFloor('0');else render();});
    document.getElementById('buildingExplode').addEventListener('change',e=>{separated=e.target.checked;render();});
    document.getElementById('buildingLeft').addEventListener('click',()=>{angle-=.3;render();});
    document.getElementById('buildingRight').addEventListener('click',()=>{angle+=.3;render();});
    document.getElementById('buildingReset').addEventListener('click',()=>{angle=-.35;tilt=33;zoom=1;topView=false;render();});
    const setZoom = value => {zoom=clamp(Math.round(value*100)/100,.65,2.5);render();};
    document.getElementById('buildingZoomIn').addEventListener('click',()=>setZoom(zoom+.15));
    document.getElementById('buildingZoomOut').addEventListener('click',()=>setZoom(zoom-.15));
    svg.addEventListener('wheel',e=>{
        if(!e.ctrlKey)return;
        e.preventDefault();
        setZoom(zoom*Math.exp(-e.deltaY*.0015));
    },{passive:false});
    document.getElementById('buildingTilt').addEventListener('input',e=>{tilt=clamp(Number(e.target.value),15,65);render();});
    svg.addEventListener('pointerdown',e=>{if(e.button!==0)return;dragging={x:e.clientX,y:e.clientY,angle,tilt};moved=false;svg.setPointerCapture(e.pointerId);});
    svg.addEventListener('pointermove',e=>{if(!dragging)return;const dx=e.clientX-dragging.x,dy=e.clientY-dragging.y;if(Math.hypot(dx,dy)>5)moved=true;if(moved&&!topView){svg.classList.add('dragging');angle=dragging.angle+dx*.009;tilt=clamp(dragging.tilt-dy*.2,15,65);render();}});
    const finish=()=>{dragging=null;svg.classList.remove('dragging');};
    svg.addEventListener('pointerup',e=>{if(!moved){const hit=document.elementFromPoint(e.clientX,e.clientY)?.closest('[data-room]');if(hit)selectRoom(hit.dataset.room);}finish();});
    svg.addEventListener('pointercancel',finish);svg.addEventListener('lostpointercapture',finish);
    roomList();render();
})();
