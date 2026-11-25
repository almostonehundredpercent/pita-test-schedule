const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

// Exercise the actual projection without needing a browser or a database.
const source = fs.readFileSync(require('node:path').join(__dirname, '../js/building-preview.js'), 'utf8');
const context = {performance, window: {matchMedia: () => ({matches: false})}, document: {getElementById: id => id === 'buildingClock' ? null : ({})}};
vm.createContext(context);
vm.runInContext(source.slice(0, source.indexOf('    function render()')) + `
    globalThis.camera = {
        rotate(value) { angle=value; fitView(); },
        view(floor, exploded) { activeFloor=floor; separated=exploded; fitView(); },
        tilt(value) { tilt=value; fitView(); },
        zoom(value) { zoom=value; fitView(); },
        scale() { return projection.scale; }, project
    };
})();`, context);
const camera = context.camera;
for (const [floor, exploded] of [['all',true],['all',false],['0',true],['3',true]]) {
    camera.view(floor,exploded);
    camera.rotate(0);
    const scale=camera.scale();
    for(let degrees=0;degrees<=360;degrees+=15) {
        camera.rotate(degrees*Math.PI/180);
        assert.ok(Math.abs(camera.scale()-scale)<1e-10,'Rotation must not change camera scale');
    }
    for(const degrees of [15,33,65]) {
        camera.tilt(degrees);
        assert.ok(Math.abs(camera.scale()-scale)<1e-10,'Tilt must not automatically zoom the model');
    }
}
camera.view('0',true);
camera.zoom(1);
const normal=camera.scale();
camera.zoom(2);
assert.ok(Math.abs(camera.scale()-normal*2)<1e-10,'Zoom must scale the model proportionally');
console.log('PASS: rotation and tilt preserve scale; explicit zoom changes it proportionally.');
