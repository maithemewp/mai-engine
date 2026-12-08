// Pins the browser target in package.json to a date.
//
//   node bin/browser-target.mjs              use today's date
//   node bin/browser-target.mjs 2027-03-01   use a given date
//
// Replaces the whole browserslist with one query, "baseline widely available on <date>".
// Pinning the date keeps a rebuild from changing on its own. npm run beta and npm run release
// run this before they build.
import { realpathSync } from 'node:fs';
import { readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const PREFIX = 'baseline widely available';

// Returns a new package object with the target set to the date, the old date (or null), and
// the new date. Does not change the object it is given.
export function withBrowserTargetDate(pkg, date) {
	const current = (pkg.browserslist ?? []).find((query) => query.startsWith(PREFIX)) ?? '';
	const from = current.match(/ on (\d{4}-\d{2}-\d{2})$/)?.[1] ?? null;

	return {
		pkg: { ...pkg, browserslist: [`${PREFIX} on ${date}`] },
		from,
		to: date,
	};
}

// Whether a string is a real calendar date written as YYYY-MM-DD. 2027-02-30 is not.
export function isDate(date) {
	const parsed = new Date(`${date}T00:00:00Z`);

	return /^\d{4}-\d{2}-\d{2}$/.test(date) && !Number.isNaN(parsed.getTime()) && parsed.toISOString().startsWith(date);
}

// Today's date as YYYY-MM-DD, in local time.
function today() {
	const now = new Date();
	const pad = (number) => String(number).padStart(2, '0');

	return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

async function main(args) {
	const date = args[0] ?? today();

	if (!isDate(date)) {
		throw new Error(`Expected a date like 2027-03-01, got "${date}".`);
	}

	const file = path.join(ROOT, 'package.json');
	const { pkg, from, to } = withBrowserTargetDate(JSON.parse(await readFile(file, 'utf8')), date);

	await writeFile(file, JSON.stringify(pkg, null, 2) + '\n');
	console.log(from === to ? `Browser target unchanged: ${to}` : `Browser target: ${from ?? 'none'} to ${to}`);
}

if (process.argv[1] && realpathSync(process.argv[1]) === realpathSync(fileURLToPath(import.meta.url))) {
	main(process.argv.slice(2)).catch((error) => {
		console.error(error.message);
		process.exitCode = 1;
	});
}
