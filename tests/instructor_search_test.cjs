const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const page = fs.readFileSync(path.join(__dirname, '../admin/instructors.php'), 'utf8');
assert.match(page, /<tr id="instructorNoMatches" hidden>\s*<td colspan="8"[^>]*>\s*<span role="status">No instructors found<\/span>/);
const rows = [
    {dataset: {search: 'Alex Smith', status: 'ACTIVE', employment: 'FULL_TIME'}, style: {}},
    {dataset: {search: 'Chris Doe', status: 'INACTIVE', employment: 'PART_TIME'}, style: {}}
];
const empty = {hidden: true};
let busy = false;
const context = {
    instructorSearch: {value: ''}, statusFilter: {value: 'ALL'}, employmentFilter: {value: 'ALL'},
    instructorTableBody: {
        querySelectorAll: () => rows,
        querySelector: selector => selector === '#instructorNoMatches' && rows.length ? empty : null,
        closest: () => busy ? {} : null
    },
    currentInstructorPage: 1, ROWS_PER_PAGE: 10,
    renderInstructorPagination(count) { context.count = count; }
};
// Run the page's own filtering and pagination logic without a database.
vm.runInNewContext(
    page.slice(page.indexOf('function getInstructorRows()'), page.indexOf('function createInstructorPageButton(')) +
    page.slice(page.indexOf('function renderInstructors()'), page.indexOf('instructorSearch.addEventListener(')),
    context
);
function check(search, status, employment, expected, showEmpty) {
    context.instructorSearch.value = search;
    context.statusFilter.value = status;
    context.employmentFilter.value = employment;
    context.renderInstructors();
    assert.equal(context.count, expected.length);
    assert.deepEqual(rows.filter(row => row.style.display !== 'none').map(row => row.dataset.search), expected);
    assert.equal(!empty.hidden, showEmpty);
}
check('  SMITH ', 'ALL', 'ALL', ['Alex Smith'], false);
check('zzzzz', 'ALL', 'ALL', [], true);
check('', 'ALL', 'ALL', ['Alex Smith', 'Chris Doe'], false);
check('', 'ACTIVE', 'PART_TIME', [], true);
check('', 'INACTIVE', 'PART_TIME', ['Chris Doe'], false);
busy = true;
check('zzzzz', 'ALL', 'ALL', [], false);
busy = false;
rows.length = 0;
check('', 'ALL', 'ALL', [], false);
console.log('Instructor search and filter tests passed');
