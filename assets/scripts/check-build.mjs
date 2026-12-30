// Fails when dist/dashboard.css is not the compilation of styles/: dist/ is committed, the projects have no build step.
// On a tag, the version of package.json must be the tag.
import {readFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';

const compiled = execFileSync('npx', [
    'sass',
    '--no-source-map',
    '--style=compressed',
    'styles/dashboard.scss',
], {encoding: 'utf8'});

if (compiled.trim() !== readFileSync('dist/dashboard.css', 'utf8').trim()) {
    console.error('dist/dashboard.css is out of date: run `npm run build` in assets/ and commit the result.');
    process.exit(1);
}
console.log('dist/dashboard.css is up to date.');

if (process.env.GITHUB_REF_TYPE === 'tag') {
    const tag = process.env.GITHUB_REF_NAME.replace(/^v/, '');
    const {version} = JSON.parse(readFileSync('package.json', 'utf8'));
    if (version !== tag) {
        console.error(`The version of assets/package.json (${version}) is not the tag (${tag}).`);
        process.exit(1);
    }
}
