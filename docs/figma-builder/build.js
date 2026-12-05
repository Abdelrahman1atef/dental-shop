// usage: node build.js   -> builds code.js (the plugin bundle) and syntax-checks it
const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');
const dir = __dirname;
const rd = (f) => fs.readFileSync(path.join(dir, f), 'utf8');
const LIBS = ['helpers.js', 'kit.js', 'engine.js'];
const taskFiles = fs.readdirSync(path.join(dir, 'tasks')).filter(f => f.endsWith('.js')).sort();
const tasks = taskFiles.map(f => '// ---- ' + f + '\n' + rd('tasks/' + f)).join('\n');
fs.writeFileSync(path.join(dir, 'code.js'), LIBS.map(rd).join('\n') + '\n' + tasks + '\n' + rd('dispatch.js'));
execSync('node --check "' + path.join(dir, 'code.js') + '"');
console.log('code.js OK, tasks:', taskFiles.join(', '));
