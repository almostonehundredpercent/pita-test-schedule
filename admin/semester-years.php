<?php
declare(strict_types=1);

// Semester names are shared by schedules. Store each year separately so that
// changing the active year never changes the identity of a historical class.
function semesterLinksExist(PDO $db): bool
{
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite') {
        return (bool)$db->query("SELECT 1 FROM sqlite_master WHERE name='semester_year_links'")->fetchColumn();
    }
    return (bool)databaseTableProbe($db,'semester_year_links')->fetchColumn();
}

function semesterRecords(PDO $db): array
{
    $links = "SELECT a.id AS academic_year_id,s.id AS semester_id FROM academic_years a CROSS JOIN semesters s
              WHERE a.status='ACTIVE' AND s.status='ACTIVE'
              UNION SELECT academic_year_id,semester_id FROM schedules
              UNION SELECT academic_year_id,semester_id FROM student_registrations";
    if (function_exists('schedulingCalendar') && schedulingCalendar($db)) {
        $links.=" UNION SELECT academic_year_id,semester_id FROM scheduling_calendar";
    }
    if (semesterLinksExist($db)) {
        $links .= ' UNION SELECT academic_year_id,semester_id FROM semester_year_links';
    }
    return $db->query("SELECT s.id,s.semester_name,y.id AS year_id,y.academic_year,
        CASE WHEN s.status='ACTIVE' AND y.status='ACTIVE' THEN 'ACTIVE' ELSE 'INACTIVE' END AS status
        FROM semesters s LEFT JOIN ($links) l ON l.semester_id=s.id
        LEFT JOIN academic_years y ON y.id=l.academic_year_id
        ORDER BY y.academic_year DESC,s.id")->fetchAll(PDO::FETCH_ASSOC);
}

function beginTermChange(PDO $db): int
{
    // Vercel does not run the Docker setup script. Initialize on first write only.
    if (!semesterLinksExist($db)) {
        $db->exec('CREATE TABLE IF NOT EXISTS semester_year_links (
            academic_year_id BIGINT NOT NULL, semester_id BIGINT NOT NULL,
            PRIMARY KEY (academic_year_id,semester_id),
            FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
            FOREIGN KEY (semester_id) REFERENCES semesters(id))');
    }
    $db->beginTransaction();
    $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite' ? '' : ' FOR UPDATE';
    $years=$db->query('SELECT id,status FROM academic_years ORDER BY id'.$lock)->fetchAll(PDO::FETCH_KEY_PAIR);
    $semesters=$db->query('SELECT id,status FROM semesters ORDER BY id'.$lock)->fetchAll(PDO::FETCH_KEY_PAIR);
    $activeYear=(int)array_search('ACTIVE',$years,true);
    $activeSemester=(int)array_search('ACTIVE',$semesters,true);
    if ($activeYear && $activeSemester) {
        // Preserve the previously effective term before either active flag changes.
        saveYearLink($db,$activeYear,$activeSemester);
    }
    return $activeYear;
}

function saveYearLink(PDO $db,int $year,int $semester): void
{
    $has=$db->prepare('SELECT 1 FROM semester_year_links WHERE academic_year_id=? AND semester_id=?');
    $has->execute([$year,$semester]);
    if (!$has->fetchColumn()) {
        $db->prepare('INSERT INTO semester_year_links (academic_year_id,semester_id) VALUES (?,?)')->execute([$year,$semester]);
    }
}

function finishYearChange(PDO $db,int $previous): void
{
    $active=(int)$db->query("SELECT id FROM academic_years WHERE status='ACTIVE'")->fetchColumn();
    if ($previous!==$active) {
        $db->exec("UPDATE semesters SET status='INACTIVE' WHERE status='ACTIVE'");
    }
    $db->commit();
}

function changeSemester(PDO $db,array $form): void
{
    $action=$form['action'] ?? '';
    $id=(int)($form['id'] ?? 0);
    $oldYear=(int)($form['original_year'] ?? 0);
    $year=(int)($form['academic_year_id'] ?? 0);
    $name=trim((string)($form['semester_name'] ?? ''));
    $status=$form['status'] ?? '';
    if ($action==='save') {
        if (!$year) throw new RuntimeException('Choose an academic year.');
        if ($name==='' || (function_exists('mb_strlen')?mb_strlen($name):strlen($name))>100) throw new RuntimeException('Enter a semester name up to 100 characters.');
        if (!in_array($status,['ACTIVE','INACTIVE'],true)) throw new RuntimeException('Choose a valid status.');
    } elseif ($action!=='delete' || !$id) throw new RuntimeException('Choose a valid semester.');
    $activeYear=beginTermChange($db);
    try {
        $match=$db->prepare('SELECT id FROM semesters WHERE LOWER(TRIM(semester_name))=LOWER(?)');
        $match->execute([$name]);
        $existing=(int)$match->fetchColumn();
        $records=semesterRecords($db);
        if (function_exists('schedulingCalendar')) {
            foreach (schedulingCalendar($db) as $period) {
                if (calendarKey($period)==="$oldYear-$id" && ($action==='delete' || $oldYear!==$year)) {
                    throw new RuntimeException('This semester has calendar dates. Keep its academic year link.');
                }
            }
        }
        $original=null;
        $shared=0;
        foreach ($records as $row) {
            if ($id && (int)$row['id']===$id) {
                $shared++;
                if ((int)$row['year_id']===$oldYear) $original=$row;
            }
            if (!$id && (int)$row['id']===$existing && (int)$row['year_id']===$year) {
                throw new RuntimeException('This semester already exists for the selected academic year. Use Edit on its row.');
            }
        }
        if ($id && !$original) throw new RuntimeException('This record changed. Reload the semester list.');
        if ($action==='delete') {
            foreach (['schedules','student_registrations','instructor_availability','faculty_subject_preferences'] as $table) {
                $used=$db->prepare("SELECT 1 FROM $table WHERE semester_id=?".($oldYear?' AND academic_year_id=?':'').' LIMIT 1');
                $used->execute($oldYear?[$id,$oldYear]:[$id]);
                if ($used->fetchColumn()) throw new RuntimeException('This semester is in use and cannot be removed.');
            }
            if ($oldYear) {
                $db->prepare('DELETE FROM semester_year_links WHERE semester_id=? AND academic_year_id=?')->execute([$id,$oldYear]);
                if ($original['status']==='ACTIVE') $db->prepare("UPDATE semesters SET status='INACTIVE' WHERE id=?")->execute([$id]);
            }
            if ($shared===1) $db->prepare('DELETE FROM semesters WHERE id=?')->execute([$id]);
        } else {
            $check=$db->prepare('SELECT id FROM academic_years WHERE id=?');
            $check->execute([$year]);
            if (!$check->fetchColumn()) throw new RuntimeException('Choose a valid academic year.');
            if ($id) {
                if ($oldYear && $oldYear!==$year) throw new RuntimeException('Use Add semester to link another year.');
                if (strcasecmp($original['semester_name'],$name)!==0) {
                    if ($shared>1 || ($existing && $existing!==$id)) throw new RuntimeException('This name is shared or already in use. Choose an existing semester.');
                    $db->prepare('UPDATE semesters SET semester_name=? WHERE id=?')->execute([$name,$id]);
                }
            } elseif ($existing) {
                $id=$existing;
            } else {
                $db->prepare("INSERT INTO semesters (semester_name,status) VALUES (?,'INACTIVE')")->execute([$name]);
                $match->execute([$name]);
                $id=(int)$match->fetchColumn();
            }
            saveYearLink($db,$year,$id);
            if ($status==='ACTIVE') {
                $db->prepare("UPDATE academic_years SET status='CLOSED' WHERE status='ACTIVE' AND id<>?")->execute([$year]);
                $db->prepare("UPDATE academic_years SET status='ACTIVE' WHERE id=?")->execute([$year]);
                $db->exec("UPDATE semesters SET status='INACTIVE' WHERE status='ACTIVE'");
                $db->prepare("UPDATE semesters SET status='ACTIVE' WHERE id=?")->execute([$id]);
            } elseif ($year===$activeYear) {
                $db->prepare("UPDATE semesters SET status='INACTIVE' WHERE id=?")->execute([$id]);
            }
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}
