// Keep every setup page independently usable. Suggestions never submit a form.
(() => {
  const byId = id => document.getElementById(id);
  const steps = [
    ['academic-years','Academic years'], ['semesters','Semesters'],
    ['programs','Programs'], ['year-levels','Year levels'], ['subjects','Subjects'],
    ['program-subjects','Curriculum'], ['sections','Blocks'], ['rooms','Rooms'],
    ['instructors','Faculty'], ['instructor-availability','Faculty hours'],
    ['faculty-preferences','Subject preferences'], ['schedule-workflow','Weekly timetable'],
    ['term-timetables','View & print schedules']
  ];
  const page = location.pathname.split('/').pop().replace(/\.php$/, '');
  const index = steps.findIndex(([route]) => route === page);
  const main = document.querySelector('main');
  if (index < 0 || !main) return;
  const nav = document.createElement('nav');
  nav.setAttribute('aria-label','Scheduling shortcuts');
  nav.className = 'd-flex d-print-none align-items-center flex-wrap gap-2 mb-3';
  nav.style.fontSize = '14px';
  function shortcut(step, text) {
    const link = document.createElement('a');
    link.href = '/admin/' + steps[step][0];
    link.className = 'btn btn-sm btn-outline-primary';
    link.textContent = text;
    nav.append(link);
    return link;
  }
  if (index === 11) return;
  if (index === 12) {
    shortcut(11,'← Weekly timetable');
  } else {
    if (index !== 10) shortcut(11,'← Timetable');
    else {
      const back = shortcut(9,'← Faculty hours');
      const teacher = byId('faculty')?.value;
      if (teacher) back.search = '?instructor_id=' + teacher;
    }
    const next = shortcut(index+1,steps[index+1][1]+' →');
    next.classList.add('ms-auto');
    if (index === 9) {
      const instructor = byId('instructor_id');
      const sync = () => next.search = instructor.value ? '?faculty='+instructor.value : '';
      if (instructor) { sync(); instructor.addEventListener('change',sync); }
    }
  }
  main.prepend(nav);
  if (page==='semesters' && byId('semester_name')) {
    const field=byId('semester_name');
    const list=document.createElement('datalist');
    list.id='standard-semesters';
    for (const name of ['1st Semester','2nd Semester','Summer']) list.append(new Option(name,name));
    field.after(list);
    field.setAttribute('list',list.id);
  }
  if (page==='subjects' && byId('subjectForm')) {
    const lecture=byId('lectureHours'), lab=byId('laboratoryHours');
    const total=document.createElement('p');
    total.className='small mt-2 mb-0';
    total.setAttribute('role','status');
    const update=()=>{
      const hours=Number(lecture.value)+Number(lab.value);
      total.textContent = hours>0 ? Number(hours.toFixed(2))+' hours per week · '+(Number(lab.value)>0 ?
        (Number(lecture.value)>0 ? 'Classroom and laboratory' : 'Laboratory') : 'Classroom') :
        'Enter weekly teaching hours so this subject can be scheduled.';
    };
    byId('subjectForm').append(total);
    byId('subjectForm').addEventListener('input',update);
    byId('subjectForm').addEventListener('focusin',update);
    byId('subjectForm').addEventListener('reset',()=>queueMicrotask(update));
    document.addEventListener('click',event=>{
      if (event.target.closest('button')) update();
    });
    update();
  }

  // Reuse a filter as the starting value of a new record, never an edit.
  function preset(button, pairs) {
    // Run after the page's own click handler has reset the add form.
    document.addEventListener('click', event => {
      if (!event.target.closest('#'+button)) return;
      for (const [from,to] of pairs) {
        const value = byId(from)?.value;
        const target = byId(to);
        if (value && target && Array.from(target.options).some(o=>o.value===value)) {
          target.value = value;
          target.dispatchEvent(new Event('change',{bubbles:true}));
        }
      }
    });
  }
  preset('addSectionBtn',[['sectionProgramFilter','programId'],['sectionYearFilter','yearLevelId']]);
  preset('addRoomBtn',[['roomTypeFilter','roomType']]);
  preset('addInstructorBtn',[['employmentFilter','employmentStatus']]);

  // Stop suggesting as soon as the administrator types their own value.
  function suggest(output, sources, compute) {
    const target = byId(output);
    if (!target) return;
    const form = target.form;
    let manual = false;
    target.addEventListener('input',()=>{manual=!!target.value});
    form.addEventListener('reset',()=>{manual=false});
    for (const source of sources) byId(source)?.addEventListener('input',()=>{
      if (manual || Number(form.elements.namedItem('id')?.value)>0) return;
      const value = compute();
      target.value=target.maxLength<0 || value.length<=target.maxLength ? value : '';
    });
  }
  suggest('sectionCode',['sectionName','programId','yearLevelId'],()=>{
    const program=byId('programId').selectedOptions[0]?.dataset.code;
    const level=byId('yearLevelId').selectedOptions[0]?.dataset.level;
    const name=byId('sectionName').value.trim().replace(/^(section|block)\s+/i,'');
    return program && level && /^[a-z0-9]{1,3}$/i.test(name)
      ? (program+'-'+level+name).toUpperCase().replace(/\s/g,'') : '';
  });
  suggest('academicYear',['startDate','endDate'],()=>{
    const start=byId('startDate').value.slice(0,4), end=byId('endDate').value.slice(0,4);
    return start && Number(end)===Number(start)+1 ? start+'-'+end : '';
  });
  suggest('yearName',['yearNumber','periodType'],()=>{
    const n=Number(byId('yearNumber').value);
    if (!Number.isInteger(n) || n<1) return '';
    const suffix=n%100>=11 && n%100<=13 ? 'th' : (['th','st','nd','rd'][n%10] || 'th');
    return n+suffix+' '+({YEAR:'Year',MONTH:'Month',TERM:'Term'}[byId('periodType').value] || '');
  });
})();
