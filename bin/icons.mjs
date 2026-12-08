// Refreshes the Font Awesome icons in assets/svg/regular and assets/svg/solid from the installed
// @fortawesome/fontawesome-free. Run with `npm run icons` after updating it. Only icons already
// in those folders are refreshed, because the set is a curated subset; to add a new icon, copy
// its file from node_modules/@fortawesome/fontawesome-free/svgs in once.
import { existsSync } from 'node:fs';
import { copyFile, readdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const STYLES = ['regular', 'solid'];
const source = (style) => path.join(ROOT, 'node_modules/@fortawesome/fontawesome-free/svgs', style);

async function main() {
	for (const style of STYLES) {
		if (!existsSync(source(style))) {
			console.error(`Font Awesome not found at ${source(style)}. Run npm ci first.`);
			process.exitCode = 1;
			return;
		}
	}

	for (const style of STYLES) {
		const to = path.join(ROOT, 'assets/svg', style);
		const missing = [];
		let copied = 0;

		for (const file of (await readdir(to)).filter((name) => name.endsWith('.svg'))) {
			try {
				await copyFile(path.join(source(style), file), path.join(to, file));
				copied++;
			} catch (error) {
				if (error.code !== 'ENOENT') {
					throw error;
				}
				missing.push(file);
			}
		}

		console.log(`Refreshed ${copied} ${style} icons`);

		// A missing icon was likely renamed in a Font Awesome upgrade, so fail loudly.
		for (const file of missing) {
			console.warn(`Warning: ${style}/${file} is not in Font Awesome any more`);
			process.exitCode = 1;
		}
	}
}

main().catch((error) => {
	console.error(error.stack ?? String(error));
	process.exitCode = 1;
});
