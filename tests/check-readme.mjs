#!/usr/bin/env node
/**
 * Assert the WordPress.org readme and plugin header agree and stay inside the
 * repository rules the plugin publishes under.
 */
import { readFileSync, existsSync } from 'node:fs';

const readme = readFileSync('readme.txt', 'utf8');
const main = readFileSync('taxonomy-tidy.php', 'utf8');
const errors = [];

const header = main.match(/^\s*\*\s*Version:\s*(\S+)/m);
const constant = main.match(/TAXONOMY_TIDY_VERSION',\s*'([^']+)'/);
const stable = readme.match(/^Stable tag:\s*(\S+)/m);
if (!header || !constant || !stable) {
	errors.push('missing plugin header Version, TAXONOMY_TIDY_VERSION, or readme Stable tag');
} else if (!(header[1] === constant[1] && constant[1] === stable[1])) {
	errors.push(`version mismatch: header ${header[1]}, constant ${constant[1]}, stable tag ${stable[1]}`);
}

for (const field of ['Requires at least', 'Tested up to', 'Requires PHP', 'License', 'Contributors', 'Tags']) {
	if (!new RegExp(`^${field}:\\s*\\S`, 'm').test(readme)) errors.push(`missing readme header: ${field}`);
}

for (const section of ['Description', 'Installation', 'Frequently Asked Questions', 'Screenshots', 'Changelog', 'Upgrade Notice']) {
	if (!new RegExp(`^== ${section} ==$`, 'm').test(readme)) errors.push(`missing readme section: ${section}`);
}

if (/<(script|iframe|style|form)\b/i.test(readme)) errors.push('readme contains raw HTML the directory rejects');

const tags = (readme.match(/^Tags:\s*(.+)$/m) || [])[1];
if (tags && tags.split(',').length > 5) errors.push('readme lists more than five tags');
if (tags && tags.split(',').some((tag) => tag.trim().length > 30)) errors.push('a readme tag is too long');

const changelog = (readme.split('== Changelog ==')[1] || '').split('== Upgrade Notice ==')[0];
const versions = [...changelog.matchAll(/^=\s*(\d+\.\d+\.\d+)\s*=$/gm)].map((entry) => entry[1]);
if (!versions.length) {
	errors.push('changelog has no version entries');
} else {
	if (versions[0] !== stable?.[1]) errors.push(`changelog starts at ${versions[0]}, stable tag is ${stable?.[1]}`);
	for (let index = 1; index < versions.length; index += 1) {
		const [a, b] = [versions[index - 1].split('.').map(Number), versions[index].split('.').map(Number)];
		const newer = a[0] > b[0] || (a[0] === b[0] && (a[1] > b[1] || (a[1] === b[1] && a[2] > b[2])));
		if (!newer) errors.push(`changelog order is wrong at ${versions[index - 1]} / ${versions[index]}`);
	}
}

const screenshots = readme.split('== Screenshots ==')[1]?.split(/^== /m)[0] || '';
const listed = (screenshots.match(/^\d+\.\s+\S/gm) || []).length;
const files = [...Array(listed).keys()].filter((index) => !existsSync(`wordpress-org-assets/screenshot-${index + 1}.png`));
if (listed && files.length) errors.push(`readme lists ${listed} screenshots but files are missing: ${files.map((i) => i + 1).join(', ')}`);
if (!listed) errors.push('no screenshots are listed in the readme');

if (errors.length) {
	for (const message of errors) console.error(`error: ${message}`);
	process.exitCode = 1;
} else {
	console.log(`readme checks passed (v${stable[1]}, ${versions.length} changelog entries, ${listed} screenshots)`);
}
