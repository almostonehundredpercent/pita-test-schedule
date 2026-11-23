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
    const roomColors = {'Classroom':'#347bd5','Laboratory':'#00a6bb','Office':'#c48b29','AVR':'#8c65d3','Library':'#16a17b','Staff space':'#b46d98'};
    const space = (id,name,short,floor,side,y,d,type='Classroom') => ({
        id,name,short,floor,code:id==='lab-a'?'LAB A':id==='lab-b'?'LAB B':/^\d+$/.test(String(id))?String(id):null,
        x:side==='left'?8:240,y,w:132,d,type,
        color:roomColors[type]||roomColors.Classroom,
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
    const officialRoomData = {
        '101': {name:'Room 101',short:'101',code:'101',capacity:49},
        'lab-a': {name:'Lab A',short:'LAB A',code:'LAB A',capacity:41,type:'Laboratory'},
        'lab-b': {name:'Lab B',short:'LAB B',code:'LAB B',capacity:28,type:'Laboratory'},
        '201': {name:'Room 201',short:'201',code:'201',capacity:59},
        '202': {name:'Room 202',short:'202',code:'202',capacity:50},
        '203': {name:'Room 203',short:'203',code:'203',capacity:53},
        engineering: {name:'Chem Lab',short:'CHEM LAB',code:'CHEM LAB',capacity:47,type:'Laboratory'},
        '204': {name:'Physics Lab',short:'PHYSICS LAB',code:'PHYSICS LAB',capacity:27,type:'Laboratory'},
        '205': {name:'Room 204',short:'204',code:'204',capacity:50},
        '206': {name:'Room 205',short:'205',code:'205',capacity:51},
        avr: {name:'Audio-Visual Room',short:'AVR',code:'AVR',capacity:80,type:'AVR'},
        '501': {name:'Room 501',short:'501',code:'501',capacity:60},
        '502': {name:'Room 502',short:'502',code:'502',capacity:60},
        '503': {name:'Room 503',short:'503',code:'503',capacity:60},
        '504': {name:'Room 504',short:'504',code:'504',capacity:71},
        '505': {name:'Room 505',short:'505',code:'505',capacity:51},
        '506': {name:'Room 506',short:'506',code:'506',capacity:60}
    };
    rooms.forEach(room=>Object.assign(room,officialRoomData[room.id]||{}));
    let occupancyData = null;
    const occupancyNode = document.getElementById('buildingOccupancyData');
    if (occupancyNode) {
        try { occupancyData = JSON.parse(occupancyNode.textContent); }
        catch (error) { console.error('Building occupancy data could not be read.', error); }
    }
    const hasOccupancyData = Boolean(occupancyData && Array.isArray(occupancyData.rooms) && Array.isArray(occupancyData.schedules));
    const ownScheduleIds = new Set((occupancyData?.ownScheduleIds || []).map(String));
    const occupancyByRoom = new Map();
    const activeUnmappedRooms = new Set();
    const unmappedRoomNames = [];
    const normalizeRoomCode = value => {
        const code=String(value||'').trim().toUpperCase();
        const numeric=code.match(/^R(\d{3})$/);
        if(numeric)return numeric[1];
        if(['LAB01','LAB-01','LAB 01'].includes(code))return 'LAB A';
        if(['LAB02','LAB-02','LAB 02'].includes(code))return 'LAB B';
        return code;
    };
    const floorIndex = room => {
        const value=String(room.floor||'').trim().toUpperCase();
        if(/GROUND|FIRST|1ST|LEVEL\s*1|FLOOR\s*0/.test(value))return 0;
        if(/SECOND|2ND|LEVEL\s*2/.test(value))return 1;
        if(/THIRD|3RD|LEVEL\s*3/.test(value))return 2;
        if(/FOURTH|4TH|LEVEL\s*4/.test(value))return 3;
        if(value==='0')return 0;
        if(/^(?:FLOOR\s*)?1$/.test(value))return 0;
        if(/^(?:FLOOR\s*)?2$/.test(value))return 1;
        if(/^(?:FLOOR\s*)?3$/.test(value))return 2;
        if(/^(?:FLOOR\s*)?4$/.test(value))return 3;
        return null;
    };
    const roomType = (value,name) => {
        const type=`${String(value||'')} ${String(name||'')}`.toUpperCase();
        return type.includes('LAB')?'Laboratory':type.includes('AVR')?'AVR':type.includes('LIBRARY')?'Library':type.includes('OFFICE')?'Office':type.includes('STAFF')?'Staff space':'Classroom';
    };
    const modelRoomByDatabaseId = new Map();
    const inventoryRoomByCode = new Map();
    if (hasOccupancyData) {
        const inventory=occupancyData.rooms.map(room=>({
            ...room,
            code:normalizeRoomCode(room.room_code),
            floor:floorIndex(room),
            nameKey:String(room.room_name||'').toUpperCase().replace(/[^A-Z0-9]/g,'')
        })).sort((a,b)=>(a.floor??99)-(b.floor??99)||a.code.localeCompare(b.code,undefined,{numeric:true}));
        const usedSlots=new Set();
        const usedCodes=new Set();
        const canonicalSecondFloor=inventory.some(room=>room.floor===1
            &&(room.nameKey.includes('PHYSICSLAB')||['PHYSICS LAB','PHY LAB','PHYS LAB'].includes(room.code)));

        inventory.forEach(room=>{
            if(!room.code){unmappedRoomNames.push(String(room.room_name||'Unknown room'));return;}
            if(usedCodes.has(room.code)){unmappedRoomNames.push(String(room.room_code||room.room_name));return;}

            let slot=null;
            if(room.floor===1) {
                const physicsRoom=room.nameKey.includes('PHYSICSLAB')||['PHYSICS LAB','PHY LAB','PHYS LAB'].includes(room.code);
                const chemistryRoom=room.nameKey.includes('CHEMLAB')||room.nameKey.includes('ENGINEERINGLAB')
                    ||['CHEM LAB','ENG LAB','ENGINEERING LAB'].includes(room.code);
                if(physicsRoom) slot=rooms.find(candidate=>candidate.id==='204');
                else if(chemistryRoom) slot=rooms.find(candidate=>candidate.id==='engineering');
                else if(['204','205','206'].includes(room.code)) {
                    const targetId=canonicalSecondFloor
                        ? ({'204':'205','205':'206'}[room.code]||null)
                        : room.code;
                    slot=targetId?rooms.find(candidate=>candidate.id===targetId):null;
                }
            }
            if(!slot)slot=rooms.find(candidate=>candidate.floor===room.floor
                &&normalizeRoomCode(candidate.code)===room.code&&!usedSlots.has(candidate.id));
            if(!slot&&room.floor!==null){
                const namedSlot=rooms.find(candidate=>candidate.floor===room.floor&&!usedSlots.has(candidate.id)
                    &&[candidate.name,officialRoomData[candidate.id]?.name].filter(Boolean)
                        .some(name=>String(name).toUpperCase().replace(/[^A-Z0-9]/g,'')===room.nameKey));
                slot=namedSlot||null;
            }
            if(!slot||usedSlots.has(slot.id)){
                unmappedRoomNames.push(String(room.room_code||room.room_name||'Unknown room'));
                usedCodes.add(room.code);
                return;
            }

            const type=roomType(room.room_type,room.room_name);
            slot.databaseCode=room.code;
            if(room.id!==undefined&&room.id!==null)modelRoomByDatabaseId.set(String(room.id),slot);
            inventoryRoomByCode.set(room.code,slot);
            if(!officialRoomData[slot.id]){
                slot.code=room.code;
                slot.name=String(room.room_name||'Room '+room.room_code);
                slot.short=room.code;
                slot.type=type;
                slot.color=roomColors[type]||roomColors.Classroom;
            }
            usedSlots.add(slot.id);
            usedCodes.add(room.code);
        });
    }
    const modelRoomByCode = new Map(rooms.filter(room=>room.code).map(room=>[normalizeRoomCode(room.code),room]));
    inventoryRoomByCode.forEach((room,code)=>modelRoomByCode.set(code,room));
    let angle = -.35, activeFloor = 'all', selected = null, separated = true, topView = false, dragging = null, moved = false;
    let tilt = 33, zoom = 1;
    const clamp = (value,min,max) => Math.min(max,Math.max(min,value));
    let projection = {scale:1,cx:0,cy:0};
    const el = (tag,attrs,text) => {const n=document.createElementNS(NS,tag);Object.entries(attrs||{}).forEach(([k,v])=>n.setAttribute(k,String(v)));if(text)n.textContent=text;return n;};
    const visibleRooms = () => rooms.filter(r=>activeFloor==='all'||r.floor===Number(activeFloor));
    const scheduleTimeMinutes = value => {
        const match=String(value||'').match(/^(\d{1,2}):(\d{2})/);
        return match ? Number(match[1])*60+Number(match[2]) : null;
    };
    const scheduleDayKey = value => String(value||'').trim().toUpperCase().slice(0,3);
    const phtParts = new Intl.DateTimeFormat('en-US',{timeZone:'Asia/Manila',weekday:'short',hour:'2-digit',minute:'2-digit',hourCycle:'h23'});
    const phtDisplay = new Intl.DateTimeFormat('en-PH',{timeZone:'Asia/Manila',dateStyle:'medium',timeStyle:'short'});
    const serverEpochMs = Number(occupancyData?.serverEpochMs)||Date.now();
    const occupancyStartedAt = performance.now();
    const occupancyNow = () => new Date(serverEpochMs+performance.now()-occupancyStartedAt);
    const getRoomOccupancy = id => occupancyByRoom.get(id)||[];
    function refreshOccupancy() {
        if(!hasOccupancyData)return;
        const now=occupancyNow();
        const parts=Object.fromEntries(phtParts.formatToParts(now).map(part=>[part.type,part.value]));
        const currentDay=String(parts.weekday||'').toUpperCase();
        const currentMinute=Number(parts.hour)*60+Number(parts.minute);
        occupancyByRoom.clear();
        activeUnmappedRooms.clear();
        occupancyData.schedules.forEach(schedule=>{
            const start=scheduleTimeMinutes(schedule.start_time),end=scheduleTimeMinutes(schedule.end_time);
            if(scheduleDayKey(schedule.day_of_week)!==currentDay||start===null||end===null||currentMinute<start||currentMinute>=end)return;
            const code=normalizeRoomCode(schedule.room_code);
            const room=(schedule.room_id!==undefined?modelRoomByDatabaseId.get(String(schedule.room_id)):null)||modelRoomByCode.get(code);
            if(!room){activeUnmappedRooms.add(String(schedule.room_code||'Unknown room'));return;}
            const activeEntry={...schedule,isOwnClass:ownScheduleIds.has(String(schedule.schedule_id))};
            const entries=occupancyByRoom.get(room.id)||[];
            entries.push(activeEntry);
            occupancyByRoom.set(room.id,entries);
        });
        const summary=document.getElementById('buildingOccupancySummary');
        if(summary){
            const count=occupancyByRoom.size;
            const mappedText=count?`${count} room${count===1?'':'s'} in class now`:'';
            const unmappedCount=activeUnmappedRooms.size;
            const unmappedText=unmappedCount?`${unmappedCount} active room${unmappedCount===1?'':'s'} not shown in model`:'';
            summary.textContent=[mappedText,unmappedText].filter(Boolean).join(' · ')||'No classes in session';
        }
        const clockNode=document.getElementById('buildingPhtClock');
        if(clockNode){clockNode.textContent=`Philippine time · ${phtDisplay.format(now)}`;clockNode.dateTime=now.toISOString();}
        if(selected)updateSelectedRoomDetails();
        else document.getElementById('buildingDetailNote').textContent=buildingNote();
        render();
    }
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
        const minX=-10,maxX=390,minY=-10,maxY=350;
        const centerX=(minX+maxX)/2,centerY=(minY+maxY)/2;
        const radiusX=Math.max(206,(maxX-minX)/2),radiusY=Math.max(190,(maxY-minY)/2);
        const diameter=2*Math.hypot(radiusX,radiusY);
        const scale=topView?Math.min(720/(radiusX*2),550/(radiusY*2)):Math.min(720/diameter,550/Math.hypot(diameter,maxZ-minZ));
        const viewAngle=topView?0:angle,elevation=tilt*Math.PI/180;
        const centerXRot=(centerX-190)*Math.cos(viewAngle)-(centerY-170)*Math.sin(viewAngle);
        const centerYRot=((centerX-190)*Math.sin(viewAngle)+(centerY-170)*Math.cos(viewAngle))*(topView?1:Math.sin(elevation));
        const centerZ=(maxZ+minZ)/2;
        projection={scale:scale*zoom,cx:centerXRot,cy:topView?centerYRot:centerYRot-centerZ*Math.cos(elevation)};
    }
    function render() {
        fitView();
        svg.replaceChildren();
        const shapes=[], labels=[], annotations=[];
        let floorDepth=0;
        const elevation=tilt*Math.PI/180;
        const depth = p => topView?p[2]:((p[0]-190)*Math.sin(angle)+(p[1]-170)*Math.cos(angle))*Math.cos(elevation)+p[2]*Math.sin(elevation);
        function face(points,fill,opacity=1,id=null,stroke='#597899') {
            shapes.push({points,fill,opacity,id,stroke,depth:floorDepth+points.reduce((sum,p)=>sum+depth(p),0)/points.length});
        }
        function box(x,y,z,w,d,h,color,opacity=1,id=null,stroke='#597899') {
            const a=[x,y,z],b=[x+w,y,z],c=[x+w,y+d,z],e=[x,y+d,z];
            const A=[x,y,z+h],B=[x+w,y,z+h],C=[x+w,y+d,z+h],E=[x,y+d,z+h];
            face([a,b,B,A],color,opacity*.65,id,stroke); face([b,c,C,B],color,opacity*.8,id,stroke);
            face([c,e,E,C],color,opacity,id,stroke); face([e,a,A,E],color,opacity*.75,id,stroke);
            face([A,B,C,E],color,opacity*.72,id,stroke);
        }
        function slopedRail(x1,z1,x2,z2,y,color='#637d99') {
            const width=2, thickness=2;
            const a=[x1,y,z1],b=[x2,y,z2],c=[x2,y,z2+thickness],d=[x1,y,z1+thickness];
            const A=[x1,y+width,z1],B=[x2,y+width,z2],C=[x2,y+width,z2+thickness],D=[x1,y+width,z1+thickness];
            face([a,b,c,d],color,.95); face([B,A,D,C],color,.95);
            face([d,c,C,D],color,.95); face([a,A,B,b],color,.85);
            face([a,d,D,A],color,.9); face([b,B,C,c],color,.9);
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
            const supports=[[0,0],[374,0],[0,312],[374,312]];
            supports.forEach(([x,y])=>box(x,y,z,6,6,50,'#7891ac',.75));
            // Two east-west flights switch back at the west landing. The
            // ground-floor flight starts beside the hallway and climbs west;
            // the return flight climbs east to the Floor 2 level.
            const stairBase=f===3?z-66:z;
            const stairX=28, stairEnd=136, stepWidth=(stairEnd-stairX)/8, stairRise=4;
            const upperY=160, lowerY=198, flightDepth=18, landingRise=32;
            for(let i=0;i<8;i++) {
                const x=stairX+i*stepWidth;
                const upperHeight=landingRise-i*stairRise;
                const lowerHeight=(i+1)*stairRise;
                box(x,upperY,stairBase,stepWidth,flightDepth,upperHeight,'#8b9fb4',1);
                box(x,lowerY,stairBase+landingRise,stepWidth,flightDepth,lowerHeight,'#9db0c3',1);
            }
            // The west landing joins both flights at their half-height level.
            box(8,upperY,stairBase+landingRise-6,20,58,6,'#b8c9d9',1);

            if(!topView) {
                const postXs=[stairX+stepWidth/2,stairX+stepWidth*2.5,stairX+stepWidth*4.5,stairX+stepWidth*6.5,stairEnd-stepWidth/2];
                slopedRail(stairX,stairBase+landingRise+8,stairEnd,stairBase+8,upperY,'#637d99');
                slopedRail(stairX,stairBase+landingRise+8,stairEnd,stairBase+landingRise+40,lowerY+flightDepth-2,'#637d99');
                postXs.forEach(x=>{
                    const stepIndex=Math.min(7,Math.floor((x-stairX)/stepWidth));
                    const upperTop=stairBase+landingRise-stepIndex*stairRise;
                    const lowerTop=stairBase+landingRise+(stepIndex+1)*stairRise;
                    box(x-1,upperY,upperTop+2,2,2,8,'#637d99',1);
                    box(x-1,lowerY+flightDepth-2,lowerTop+2,2,2,8,'#637d99',1);
                });
                // Guard the outside edge of the landing while leaving both
                // flight openings clear.
                box(8,upperY,stairBase+landingRise+8,2,58,2,'#637d99',.95);
                [upperY,188,lowerY+16].forEach(y=>box(8,y,stairBase+landingRise,2,2,10,'#637d99',1));
            }

            labels.push({p:[20,189,stairBase+landingRise],text:'STAIRS',small:true,compact:true});
            if(f===0) {
                labels.push({p:[116,169,stairBase+4],text:'GROUND FLOOR',small:true,compact:true});
                labels.push({p:[116,207,stairBase+64],text:'FLOOR 2',small:true,compact:true});
            }
            if(topView) {
                annotations.push({from:[stairEnd-4,169,z+2],to:[stairX+8,169,z+2]});
                annotations.push({from:[stairX+8,207,z+2],to:[stairEnd-4,207,z+2]});
            }
            visibleRooms().filter(r=>r.floor===f).forEach(r=>{
                const chosen=selected===r.id;
                const entries=getRoomOccupancy(r.id);
                const ownClass=entries.some(entry=>entry.isOwnClass);
                const activeClass=entries.length>0;
                const roomFill=ownClass?'#00bda5':activeClass?'#2589e8':r.color;
                const roomStroke=ownClass?'#c7fff4':activeClass?'#b9e5ff':'#597899';
                const roomOpacity=ownClass?0.88:activeClass?0.78:chosen?0.85:0.35;
                box(r.x,r.y,z+2,r.w,r.d,44,roomFill,roomOpacity,r.id,roomStroke);
                face([[r.x,r.y,z+3],[r.x+r.w,r.y,z+3],[r.x+r.w,r.y+r.d,z+3],[r.x,r.y+r.d,z+3]],roomFill,ownClass?0.83:activeClass?0.72:chosen?0.8:0.35,r.id,roomStroke);
                // The Cashier door opens from its north wall into the stairwell.
                if(r.id==='cashier'&&f===0&&/CASHIER/i.test(r.name)) {
                    box(r.x+r.w*.68,r.y,z+(topView?47:3),15,2,23,'#f5e1b1',.95,r.id);
                } else {
                    // Other doors face the central hallway.
                    const doorX=r.side==='left'?r.x+r.w-2:r.x;
                    box(doorX,r.y+r.d*.55,z+(topView?47:3),2,15,23,'#f5e1b1',.95,r.id);
                }
                labels.push({p:[r.x+r.w/2,r.y+r.d/2,z+47],text:r.short,id:r.id,color:r.color,occupancy:ownClass?'YOUR CLASS':activeClass?'IN CLASS NOW':''});
            });
            if(activeFloor==='all')labels.push({node:el('text',{x:16,y:project([0,170,z+25])[1],'font-size':13,'font-weight':700,fill:'#64809f'},f===0?'GROUND':`${f+1} / FLOOR`)});
        });
        shapes.sort((a,b)=>a.depth-b.depth).forEach(s=>{
            const entries=s.id?getRoomOccupancy(s.id):[];
            const ownClass=entries.some(entry=>entry.isOwnClass),activeClass=entries.length>0;
            const n=el('polygon',{points:s.points.map(p=>project(p).join(',')).join(' '),fill:s.fill,'fill-opacity':s.opacity,stroke:s.stroke,'stroke-width':ownClass?2.8:activeClass?2: selected===s.id?1.4:.65,'stroke-opacity':activeClass?1:.5});
            if(s.id){n.dataset.room=s.id;n.style.cursor='pointer';}svg.append(n);
        });
        annotations.forEach(a=>{
            const [x1,y1]=project(a.from),[x2,y2]=project(a.to),angle=Math.atan2(y2-y1,x2-x1);
            const bx=x2-8*Math.cos(angle),by=y2-8*Math.sin(angle);
            const px=-Math.sin(angle),py=Math.cos(angle);
            svg.append(el('line',{x1,y1,x2,y2,stroke:'#31536f','stroke-width':2.2,'stroke-linecap':'round'}));
            const arrowPoints=[
                String(x2)+','+String(y2),
                String(bx+3.5*px)+','+String(by+3.5*py),
                String(bx-3.5*px)+','+String(by-3.5*py)
            ].join(' ');
            svg.append(el('polygon',{points:arrowPoints,fill:'#31536f'}));
        });
        labels.forEach(l=>{
            if(l.node){svg.append(l.node);return;}
            const [x,y]=project(l.p),g=el('g',l.id?{'data-room':l.id}:{});
            const overviewLabel=activeFloor==='all'&&Boolean(l.id);
            const overviewText=overviewLabel?({
                'TEACHER LOUNGE':'T. LOUNGE',
                'TEACHER CR':'T. CR',
                'PRESIDENT':'PRES.',
                'SO OFFICE':'SO',
                'ENG LAB':'ENG. LAB'
            }[l.text]||l.text):l.text;
            const statusWidth=l.occupancy?l.occupancy.length*5.3+18:0;
            const width=l.compact?l.text.length*3.2+10:overviewLabel?Math.max(34,overviewText.length*5.5+12,statusWidth):Math.max(l.text.length*(l.small?7:9)+18,statusWidth);
            const labelHeight=l.compact?16:overviewLabel?(l.occupancy?34:18):l.occupancy?40:28;
            const labelTop=l.compact?y-8:overviewLabel?(l.occupancy?y-18:y-9):l.occupancy?y-21:y-17;
            const chipFill=l.occupancy==='YOUR CLASS'?'#d7fff6':l.occupancy?'#dff4ff':l.small?'#e5edf5':'#ffffff';
            const chipText=l.occupancy==='YOUR CLASS'?'#005447':l.occupancy?'#073a61':l.small?'#395674':'#153755';
            g.append(el('rect',{x:x-width/2,y:labelTop,width,height:labelHeight,rx:5,fill:chipFill,'fill-opacity':.98,stroke:l.occupancy==='YOUR CLASS'?'#00bda5':l.occupancy?'#2589e8':l.color||'#b3c5d9','stroke-width':selected===l.id?2:1}));
            g.append(el('text',{x,y:l.occupancy?y-5:y+(overviewLabel?3:2),'text-anchor':'middle',fill:chipText,'font-size':l.compact?7.5:overviewLabel?9:l.small?12:15,'font-weight':700},overviewText));
            if(l.occupancy)g.append(el('text',{x,y:y+11,'text-anchor':'middle',fill:chipText,'font-size':8.5,'font-weight':800},l.occupancy));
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
        const occupancyDescription=hasOccupancyData?[
            occupancyByRoom.size?`${occupancyByRoom.size} mapped room${occupancyByRoom.size===1?' is':'s are'} in class now${[...occupancyByRoom.values()].some(entries=>entries.some(entry=>entry.isOwnClass))?'; your class is highlighted':''}.`:'',
            activeUnmappedRooms.size?`${activeUnmappedRooms.size} active scheduled room${activeUnmappedRooms.size===1?' has':'s have'} no matching floor-plan slot and cannot be shown.`:'',
        ].filter(Boolean).join(' ')||'No classes are in session right now.':'';
        svg.setAttribute('aria-label',`${topView?'Floor plan':'Four-storey building model'} based on the supplied layout. ${topView?'Front entrance is at the bottom.':'Drag sideways to rotate and vertically to tilt.'} ${occupancyDescription} Select rooms using the room list. The ground-floor stairs run west from the hallway side to a landing, then return east to Floor 2. Room doors face the central hallway.`);
        document.querySelectorAll('[data-room-button]').forEach(b=>{
            const room=rooms.find(item=>item.id===b.dataset.roomButton);
            const entries=getRoomOccupancy(b.dataset.roomButton);
            const ownClass=entries.some(entry=>entry.isOwnClass);
            const activeClass=entries.length>0;
            b.textContent=`${room?.short||b.textContent}${ownClass?' · YOUR CLASS':activeClass?' · IN CLASS':''}`;
            b.setAttribute('aria-label',(room?.name||'Room')+(room?.capacity?', capacity '+room.capacity+' students':'')+(ownClass?', your class is in session':activeClass?', class in session':''));
            b.setAttribute('aria-pressed',String(b.dataset.roomButton===selected));
        });
    }
    const displayScheduleTime = value => {
        const minute=scheduleTimeMinutes(value);
        if(minute===null)return String(value||'');
        const hour=Math.floor(minute/60),minutes=String(minute%60).padStart(2,'0');
        return `${hour%12||12}:${minutes} ${hour>=12?'PM':'AM'}`;
    };
    function buildingNote() {
        const notes=['Position follows the supplied sketch; dimensions are approximate. Live classes are based on published schedules and Philippine time.'];
        const unknown=[...new Set([...unmappedRoomNames,...activeUnmappedRooms])];
        if(unknown.length)notes.push(`Rooms that could not be matched to an existing floor-plan slot are not shown in the model: ${unknown.join(', ')}. Check their room codes and floor assignments in room management.`);
        return notes.join(' ');
    }
    function updateSelectedRoomDetails() {
        const room=rooms.find(item=>item.id===selected);if(!room)return;
        const entries=getRoomOccupancy(room.id);
        const livePanel=document.getElementById('buildingRoomClasses');
        if(livePanel){
            livePanel.replaceChildren();
            livePanel.hidden=entries.length===0;
            entries.forEach(entry=>{
                const card=document.createElement('article');
                card.className=`building-live-class${entry.isOwnClass?' is-own-class':''}`;
                const label=document.createElement('strong');
                label.textContent=`${entry.isOwnClass?'Your class':'In class now'} · ${entry.subject_code}${entry.subject_name?` · ${entry.subject_name}`:''}`;
                const section=document.createElement('span');
                section.textContent=`Section: ${entry.section_code||'Not specified'}`;
                const instructor=document.createElement('span');
                instructor.textContent=`Instructor: ${entry.instructor_name||'Not specified'}`;
                const time=document.createElement('span');
                const day=String(entry.day_of_week||'').toLowerCase().replace(/^./,first=>first.toUpperCase());
                time.textContent=`${day} · ${displayScheduleTime(entry.start_time)}–${displayScheduleTime(entry.end_time)} PHT · Room ${room.code||room.short}`;
                card.append(label,section,instructor,time);
                livePanel.append(card);
            });
        }
        document.getElementById('buildingDetailFloor').textContent=floors[room.floor].toUpperCase();
        document.getElementById('buildingDetailTitle').textContent=room.name;
        const capacityNote=Number.isFinite(Number(room.capacity))?' Capacity: '+room.capacity+' students.':'';
        const roomDescription=entries.length
            ? entries.some(entry=>entry.isOwnClass)?'Your published class is in session at this room.':'A published class is in session at this room.'
            :room.type+' in the '+room.side+' wing, off the central hallway.';
        document.getElementById('buildingDetailText').textContent=roomDescription+capacityNote;
        document.getElementById('buildingDetailNote').textContent=buildingNote();
    }
    function selectRoom(id) {
        const room=rooms.find(item=>item.id===id);if(!room)return;
        selected=id;
        updateSelectedRoomDetails();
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
            rooms.filter(r=>r.floor===f).forEach(r=>{const b=document.createElement('button');b.type='button';b.textContent=r.short;b.title=r.capacity?r.name+' · Capacity: '+r.capacity+' students':r.name;b.setAttribute('aria-label',r.name+(r.capacity?', capacity '+r.capacity+' students':''));b.dataset.roomButton=r.id;b.style.setProperty('--room-color',r.color);b.addEventListener('click',()=>selectRoom(r.id));buttons.append(b);});group.append(buttons);list.append(group);
        });
    }
    function changeFloor(floor) {
        activeFloor=floor;selected=null;if(floor==='all')topView=false;
        const livePanel=document.getElementById('buildingRoomClasses');
        if(livePanel){livePanel.replaceChildren();livePanel.hidden=true;}
        document.querySelectorAll('[data-floor]').forEach(t=>t.setAttribute('aria-pressed',String(t.dataset.floor===floor)));
        document.getElementById('buildingDetailFloor').textContent=floor==='all'?'THE BUILDING':floors[Number(floor)].toUpperCase();
        document.getElementById('buildingDetailTitle').textContent='Choose a room to explore';
        document.getElementById('buildingDetailText').textContent='The front balconies face the entrance. Rooms sit on either side of the central hallway.';
        document.getElementById('buildingDetailNote').textContent=buildingNote();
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
    roomList();
    if(hasOccupancyData){
        refreshOccupancy();
        const firstMinuteDelay=60000-(occupancyNow().getTime()%60000);
        setTimeout(()=>{refreshOccupancy();setInterval(refreshOccupancy,60000);},firstMinuteDelay);
        document.addEventListener('visibilitychange',()=>{if(!document.hidden)refreshOccupancy();});
    }else render();
})();
