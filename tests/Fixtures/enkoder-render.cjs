// Test-only execution of the pinned original plugin's generated inline decoder.
const vm = require('node:vm');
let input = '';
process.stdin.setEncoding('utf8');
process.stdin.on('data', chunk => input += chunk);
process.stdin.on('end', () => {
    const replacements = new Map();
    const scriptNode = {parentNode: {removeChild() {}}};
    const context = {document: {currentScript: scriptNode, getElementById(id) {
        return {set outerHTML(value) { replacements.set(id, value); }};
    }}};
    input = input.replace(/<script\b[^>]*>([\s\S]*?)<\/script>/gi, (_, code) => {
        vm.runInNewContext(code, context, {timeout: 1000});
        return '';
    });
    input = input.replace(/<span id="([^"]+)">[\s\S]*?<\/span>/g, (original, id) => replacements.get(id) ?? original);
    process.stdout.write(input.trim());
});
