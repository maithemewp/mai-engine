// Checks for bin/browser-target.mjs. Run with `npm run test:build`.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isDate, withBrowserTargetDate } from '../../bin/browser-target.mjs';

test('accepts only real dates', () => {
	assert.ok(isDate('2027-03-01'));
	assert.ok(isDate('2028-02-29'));
	assert.ok(!isDate('2027-02-30'));
	assert.ok(!isDate('2027-13-01'));
	assert.ok(!isDate('2027-3-1'));
	assert.ok(!isDate('tomorrow'));
});

test('moves a dated target to the new date', () => {
	const result = withBrowserTargetDate({ browserslist: ['baseline widely available on 2026-12-08'] }, '2027-03-01');
	assert.equal(result.from, '2026-12-08');
	assert.equal(result.to, '2027-03-01');
	assert.deepEqual(result.pkg.browserslist, ['baseline widely available on 2027-03-01']);
});

test('leaves the input object unchanged', () => {
	const input = { browserslist: ['baseline widely available on 2026-12-08'] };
	withBrowserTargetDate(input, '2027-03-01');
	assert.deepEqual(input, { browserslist: ['baseline widely available on 2026-12-08'] });
});

test('reports no old date for an undated target', () => {
	const result = withBrowserTargetDate({ browserslist: ['baseline widely available'] }, '2027-03-01');
	assert.equal(result.from, null);
	assert.deepEqual(result.pkg.browserslist, ['baseline widely available on 2027-03-01']);
});

test('keeps the other package.json keys', () => {
	const input = { name: 'x', scripts: { a: 'b' }, browserslist: ['baseline widely available on 2026-12-08'] };
	const result = withBrowserTargetDate(input, '2027-03-01');
	assert.equal(result.pkg.name, 'x');
	assert.deepEqual(result.pkg.scripts, { a: 'b' });
});
