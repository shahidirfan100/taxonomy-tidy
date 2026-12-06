#!/usr/bin/env node
/**
 * Guard the admin stylesheet against the design rules this plugin ships with:
 * 4px spacing, readable type, no decorative effects, WordPress-native labels.
 */
import { readFileSync } from 'node:fs';

const file = 'assets/css/admin.css';
const css = readFileSync(file, 'utf8');
const errors = [];
const warnings = [];

const bracesOpen = (css.match(/\{/g) || []).length;
const bracesClose = (css.match(/\}/g) || []).length;
if (bracesOpen !== bracesClose) errors.push(`unbalanced braces: ${bracesOpen} { vs ${bracesClose} }`);

const selectorBlock = /([^{}]+)\{([^}]*)\}/g;
const spacing = /^(padding|margin|gap|row-gap|column-gap)(-(top|right|bottom|left|block|inline))?$/;
let match;
let selectors = 0;
while ((match = selectorBlock.exec(css)) !== null) {
	const selector = match[1].trim();
	const body = match[2];
	if (selector.startsWith('@media') || selector.startsWith('@supports')) continue;
	selectors += 1;

	for (const declaration of body.split(';')) {
		const colon = declaration.indexOf(':');
		if (colon < 0) continue;
		const property = declaration.slice(0, colon).trim().toLowerCase();
		const value = declaration.slice(colon + 1).trim();

		if (property === 'text-transform' && value === 'uppercase') {
			errors.push(`${selector}: uppercase label text (${declaration.trim()})`);
		}
		if (property === 'font-weight' && ['700', '800', '900', 'bold', 'bolder'].includes(value)) {
			errors.push(`${selector}: font weight ${value} exceeds the 600 ceiling`);
		}
		if (property === 'font-size') {
			const size = value.match(/^(\d+(?:\.\d+)?)px$/);
			if (size && Number(size[1]) < 11) errors.push(`${selector}: font-size ${value} is below 11px`);
		}
		if (/(^|-)gradient$|gradient\(/.test(property) || /gradient\(/.test(value)) {
			errors.push(`${selector}: gradient decoration (${declaration.trim()})`);
		}
		if (['text-shadow', 'filter'].includes(property)) {
			errors.push(`${selector}: ${property} adds a decorative effect`);
		}
		if (property === 'animation' || property === 'animation-name') {
			errors.push(`${selector}: looping or decorative animation`);
		}
		if (spacing.test(property)) {
			for (const px of value.matchAll(/(-?\d+(?:\.\d+)?)px/g)) {
				if (Number(px[1]) % 4 !== 0) errors.push(`${selector}: ${property} ${value} is off the 4px grid`);
			}
		}
	}
}

if (/@keyframes/.test(css)) errors.push('@keyframes adds motion the admin does not need');
if (!/--tt-primary:\s*#155b45/i.test(css) || !/--tt-primary-hover:\s*#104735/i.test(css)) {
	errors.push('brand colors #155b45 / #104735 are missing from the .tt-wrap palette');
}
if (!/@media \(max-width: 782px\)/.test(css)) warnings.push('no 782px admin breakpoint found');

for (const message of warnings) console.warn(`warn: ${message}`);
if (errors.length) {
	for (const message of errors) console.error(`error: ${message}`);
	process.exitCode = 1;
} else {
	console.log(`admin CSS checks passed (${selectors} rule blocks)`);
}
