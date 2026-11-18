(() => {
    'use strict';
    const svg = document.getElementById('buildingModel');
    if (!svg) return;
    const NS = 'http://www.w3.org/2000/svg';
    const floors = ['Ground floor', 'Second floor', 'Third floor', 'Fourth floor'];
    const rooms = [
        {id:'lab1',name:'Computer Lab 1',short:'LAB 1',floor:0,x:8,y:14,w:132,d:185,color:'#00a6bb',type:'Computer laboratory'},
        {id:'lab2',name:'Computer Lab 2',short:'LAB 2',floor:0,x:240,y:14,w:132,d:185,color:'#00a6bb',type:'Computer laboratory'},
        ...Array.from({length:5},(_,i)=>({id:'room2'+i,name:'Classroom 2'+(i+1),short:'2'+(i+1),floor:1,x:8+i*74,y:14,w:68,d:142,color:'#347bd5',type:'Classroom'})),
        {id:'avr',name:'Audio-Visual Room',short:'AVR',floor:2,x:8,y:14,w:178,d:142,color:'#8c65d3',type:'Presentations and gatherings'},
        {id:'library',name:'Library',short:'LIBRARY',floor:2,x:194,y:14,w:178,d:142,color:'#16a17b',type:'Reading and study space'},
        ...Array.from({length:5},(_,i)=>({id:'room4'+i,name:'Classroom 4'+(i+1),short:'4'+(i+1),floor:3,x:8+i*74,y:14,w:68,d:142,color:'#d79026',type:'Classroom'}))
    ];
    let angle = -.35, activeFloor = 'all', selected = null, separated = true, dragging = null, moved = false;
    const el = (tag,attrs,text) => {const n=document.createElementNS(NS,tag);Object.entries(attrs||{}).forEach(([k,v])=>n.setAttribute(k,String(v)));if(text)n.textContent=text;return n;};
    const visibleRooms = () => rooms.filter(r=>activeFloor==='all'||r.floor===Number(activeFloor));
    function project(p) {
        const x=p[0]-190,y=p[1]-110;
        return [440+(x*Math.cos(angle)-y*Math.sin(angle))*1.35,(activeFloor==='all'?610:465)+(x*Math.sin(angle)+y*Math.cos(angle))*.57-p[2]*1.16];
    }
    function render() {
        svg.replaceChildren();
        const shapes=[], labels=[];
        let floorDepth=0;
        const depth = p => (p[0]-190)*Math.sin(angle)+(p[1]-110)*Math.cos(angle)+p[2]*.4;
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
        // The open passage is continuous from the entrance to the rear of the ground floor.
        const visibleFloors=activeFloor==='all'?[0,1,2,3]:[Number(activeFloor)];
        visibleFloors.forEach(f=>{
            floorDepth=f*10000;
            const z=activeFloor==='all'?f*(separated?135:66):0;
            box(-10,-10,z-8,400,240,8,'#b3c5d9',.95);
            if(f===0) {
                face([[148,-8,z+1],[232,-8,z+1],[232,228,z+1],[148,228,z+1]],'#364b61',1);
                for(let y=0;y<220;y+=36)face([[188,y,z+2],[192,y,z+2],[192,y+18,z+2],[188,y+18,z+2]],'#f6d75b',1,null,'none');
                // A small car indicates the passage's intended scale.
                box(166,150,z+3,30,57,12,'#e6edf5');box(170,161,z+15,22,28,9,'#3586b7');
                labels.push({p:[190,-18,z+2],text:'VEHICLE PASSAGE',small:true});
            } else {
                face([[6,165,z+1],[374,165,z+1],[374,210,z+1],[6,210,z+1]],'#dce6f0',.85);
                labels.push({p:[190,191,z+2],text:'CORRIDOR',small:true});
            }
            // Slim structural columns and a rear stair core keep the floor plates legible.
            [[0,0],[374,0],[0,214],[374,214]].forEach(([x,y])=>box(x,y,z,6,6,50,'#7891ac',.75));
            if(f>0)for(let i=0;i<6;i++)box(337,168+i*6,z+2,32,5,2+i*3,'#8ea6be',.9);
            visibleRooms().filter(r=>r.floor===f).forEach(r=>{
                const chosen=selected===r.id;
                box(r.x,r.y,z+2,r.w,r.d,44,r.color,chosen ? 0.85 : 0.35,r.id);
                face([[r.x,r.y,z+3],[r.x+r.w,r.y,z+3],[r.x+r.w,r.y+r.d,z+3],[r.x,r.y+r.d,z+3]],r.color,chosen ? 0.8 : 0.35,r.id);
                labels.push({p:[r.x+r.w/2,r.y+r.d*.62,z+47],text:r.short,id:r.id,color:r.color});
            });
            const floorLabel=el('text',{x:26,y:project([0,110,z+25])[1],'font-size':13,'font-weight':700,fill:'#64809f'},f===0?'GROUND':`${f+1} / FLOOR`);
            labels.push({node:floorLabel});
        });
        shapes.sort((a,b)=>a.depth-b.depth).forEach(s=>{
            const n=el('polygon',{points:s.points.map(p=>project(p).join(',')).join(' '),fill:s.fill,'fill-opacity':s.opacity,stroke:s.stroke,'stroke-width':.65,'stroke-opacity':.5});
            if(s.id){n.dataset.room=s.id;n.style.cursor='pointer';}svg.append(n);
        });
        labels.forEach(l=>{
            if(l.node){svg.append(l.node);return;}
            const [x,y]=project(l.p),g=el('g',l.id?{'data-room':l.id}:{});
            const width=l.text.length*(l.small?5.4:7.2)+16;
            g.append(el('rect',{x:x-width/2,y:y-14,width,height:22,rx:5,fill:l.small?'#e5edf5':'#ffffff','fill-opacity':.96,stroke:l.color||'#b3c5d9','stroke-width':selected===l.id?2:1}));
            g.append(el('text',{x,y:y+1,'text-anchor':'middle',fill:l.small?'#395674':'#153755','font-size':l.small?9:11,'font-weight':700},l.text));
            if(l.id)g.style.cursor='pointer';svg.append(g);
        });
        document.getElementById('buildingViewLabel').textContent=activeFloor==='all'?'Four floors · 14 spaces':`${floors[Number(activeFloor)]} · ${visibleRooms().length} spaces`;
        document.querySelectorAll('[data-room-button]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.roomButton===selected)));
    }
    function selectRoom(id) {
        const r=rooms.find(r=>r.id===id);if(!r)return;selected=id;
        document.getElementById('buildingDetailFloor').textContent=floors[r.floor].toUpperCase();
        document.getElementById('buildingDetailTitle').textContent=r.name;
        document.getElementById('buildingDetailText').textContent=r.floor===0?'A computer laboratory beside the central vehicle passage.':r.type+'. Accessed from the shared floor corridor.';
        document.getElementById('buildingDetailNote').textContent='Illustrative room label. Schedule assignments will be connected after the layout is approved.';
        render();
    }
    function roomList() {
        const list=document.getElementById('buildingRoomList');list.replaceChildren();
        floors.forEach((name,f)=>{
            if(activeFloor!=='all'&&f!==Number(activeFloor))return;
            const group=document.createElement('section');group.className='building-room-group';
            const title=document.createElement('h3');title.textContent=name;group.append(title);
            const buttons=document.createElement('div');buttons.className='building-room-buttons';
            rooms.filter(r=>r.floor===f).forEach(r=>{const b=document.createElement('button');b.type='button';b.textContent=r.short;b.setAttribute('aria-label',r.name);b.dataset.roomButton=r.id;b.style.setProperty('--room-color',r.color);b.addEventListener('click',()=>selectRoom(r.id));buttons.append(b);});group.append(buttons);list.append(group);
        });
    }
    document.querySelectorAll('[data-floor]').forEach(b=>b.addEventListener('click',()=>{
        activeFloor=b.dataset.floor;selected=null;
        document.querySelectorAll('[data-floor]').forEach(t=>t.setAttribute('aria-pressed',String(t===b)));
        document.getElementById('buildingExplode').disabled=activeFloor!=='all';roomList();render();
    }));
    document.getElementById('buildingExplode').addEventListener('change',e=>{separated=e.target.checked;render();});
    document.getElementById('buildingLeft').addEventListener('click',()=>{angle-=.3;render();});
    document.getElementById('buildingRight').addEventListener('click',()=>{angle+=.3;render();});
    document.getElementById('buildingReset').addEventListener('click',()=>{angle=-.35;render();});
    svg.addEventListener('pointerdown',e=>{dragging={x:e.clientX,angle};moved=false;svg.setPointerCapture(e.pointerId);});
    svg.addEventListener('pointermove',e=>{if(!dragging)return;const dx=e.clientX-dragging.x;if(Math.abs(dx)>5)moved=true;if(moved){svg.classList.add('dragging');angle=dragging.angle+dx*.009;render();}});
    const finish=()=>{dragging=null;svg.classList.remove('dragging');};
    svg.addEventListener('pointerup',e=>{if(!moved){const hit=document.elementFromPoint(e.clientX,e.clientY)?.closest('[data-room]');if(hit)selectRoom(hit.dataset.room);}finish();});
    svg.addEventListener('pointercancel',finish);svg.addEventListener('lostpointercapture',finish);
    roomList();render();
})();
