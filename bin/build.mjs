// Builds Mai Engine's CSS and JS.
//
//   node bin/build.mjs            build everything
//   node bin/build.mjs css        build one side (css or js)
//   node bin/build.mjs --watch    build, then rebuild on change
import { realpathSync, watch } from 'node:fs';
import { mkdir, readdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import * as sass from 'sass-embedded';
import postcss from 'postcss';
import autoprefixer from 'autoprefixer';
import cssnano from 'cssnano';
import sortMediaQueries from 'postcss-sort-media-queries';
import combineSelectors from 'postcss-combine-duplicated-selectors';
import discardDuplicates from 'postcss-discard-duplicates';
import pxtorem from 'postcss-pxtorem';
import * as esbuild from 'esbuild';

// The repo root. Every path below is relative to it, so the build works from any folder.
export const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const at = (rel) => path.join(ROOT, rel);

// The outputs. Each stylesheet named here builds to assets/css/<name>.min.css.
// Every assets/scss/themes/*.scss builds to assets/css/themes/<name>.min.css, and every
// assets/scss/plugins/*.scss to assets/css/<name>.min.css; both get px to rem conversion.
// Every assets/js/*.js minifies to assets/js/min/<name>.min.js, and assets/js/blocks/blocks.js
// bundles to assets/js/min/blocks.js.
const STYLESHEETS = ['main', 'header', 'page-header', 'blocks', 'utilities', 'footer', 'load-more', 'admin', 'desktop', 'deprecated', 'editor', 'plugins'];

// File names in a folder with the given extension, without it. Partials (_name) are skipped.
const namesIn = async (dir, ext) => (await readdir(at(dir)))
	.filter((file) => file.endsWith(ext) && !file.startsWith('_'))
	.map((file) => path.basename(file, ext))
	.sort();

export async function cssEntries() {
	return [
		...STYLESHEETS.map((name) => ({ src: `assets/scss/${name}.scss`, out: `assets/css/${name}.min.css`, rem: false })),
		...(await namesIn('assets/scss/themes', '.scss')).map((name) => ({ src: `assets/scss/themes/${name}.scss`, out: `assets/css/themes/${name}.min.css`, rem: true })),
		...(await namesIn('assets/scss/plugins', '.scss')).map((name) => ({ src: `assets/scss/plugins/${name}.scss`, out: `assets/css/${name}.min.css`, rem: true })),
	];
}

export async function jsEntries() {
	return {
		plain: (await namesIn('assets/js', '.js')).map((name) => `assets/js/${name}.js`),
		blocks: { src: 'assets/js/blocks/blocks.js', out: 'assets/js/min/blocks.js' },
	};
}

// Writes a built file only when its contents changed. WordPress versions Mai's assets by
// file date, so an untouched file keeps its URL and browsers keep their cached copy.
async function writeIfChanged(file, contents) {
	const old = await readFile(file).catch(() => null);
	if (old && Buffer.compare(old, Buffer.from(contents)) === 0) {
		return;
	}
	await mkdir(path.dirname(file), { recursive: true });
	await writeFile(file, contents);
	console.log(`  wrote ${path.relative(ROOT, file)}`);
}

const cssPlugins = (rem) => [
	sortMediaQueries(),
	autoprefixer(),
	cssnano({
		// convertValues strips the unit off zero lengths (`0px` to `0`). That is fine in normal
		// declarations but invalid in an `@property` descriptor: a `<length>` initial-value needs
		// its unit, and a bad value silently unregisters the property.
		disable: ['convertValues'],
		options: {
			discardComments: { removeAll: true },
			// Rule merging has a bug where it can rewrite
			// `[data-content-align="start"] > .wp-block-cover__inner-container > .wp-block[data-align="full"]`
			// into bare `.wp-block[data-align="full"]` when another rule shares an !important margin,
			// which then applies to every full width block in the editor.
			merge: { rules: false },
		},
	}),
	combineSelectors(),
	discardDuplicates(),
	...(rem ? [pxtorem({ rootValue: 16, replace: true, mediaQuery: false })] : []),
];

export async function buildCss() {
	const compiler = await sass.initAsyncCompiler();
	try {
		await Promise.all((await cssEntries()).map(async ({ src, out, rem }) => {
			const { css } = await compiler.compileAsync(at(src), {
				style: 'compressed',
				loadPaths: [at('assets/scss')],
				charset: false,
				silenceDeprecations: ['import'],
			});
			const result = await postcss(cssPlugins(rem)).process(css, { from: at(src), to: at(out), map: false });
			if (result.css.startsWith('﻿')) {
				throw new Error(`${out} starts with a byte-order mark`);
			}
			await writeIfChanged(at(out), result.css);
		}));
	} finally {
		await compiler.dispose();
	}
}

export async function buildJs() {
	const { plain, blocks } = await jsEntries();
	const shared = { absWorkingDir: ROOT, minify: true, write: false, logLevel: 'warning' };
	const results = await Promise.all([
		// Plain scripts: no bundle and no format, so their top-level functions stay global.
		// global.js defines maiToggleAriaValues, which menus.js and others call.
		esbuild.build({
			...shared,
			entryPoints: plain.map(at),
			outdir: at('assets/js/min'),
			entryNames: '[name].min',
		}),
		// The block editor script: JSX through WordPress's own React, bundled into one file.
		esbuild.build({
			...shared,
			entryPoints: [at(blocks.src)],
			outfile: at(blocks.out),
			bundle: true,
			format: 'iife',
			loader: { '.js': 'jsx' },
			jsxFactory: 'wp.element.createElement',
			jsxFragment: 'wp.element.Fragment',
		}),
	]);
	for (const file of results.flatMap((result) => result.outputFiles)) {
		await writeIfChanged(file.path, file.contents);
	}
}

const timed = async (label, build) => {
	const start = performance.now();
	await build();
	console.log(`${label} built in ${Math.round(performance.now() - start)}ms`);
};

// Runs a build, and reruns it once more if a change came in while it ran. Errors are
// printed, not thrown, so a typo while watching does not stop the watcher.
function rebuilder(label, build) {
	let timer = null;
	let running = false;
	let again = false;
	const run = async () => {
		if (running) {
			again = true;
			return;
		}
		running = true;
		await timed(label, build).catch((error) => console.error(`${label} failed:\n${error.message}`));
		running = false;
		if (again) {
			again = false;
			run();
		}
	};
	// Editors often save in several steps, so wait for changes to settle first.
	return () => {
		clearTimeout(timer);
		timer = setTimeout(run, 100);
	};
}

async function main(args) {
	const only = args.find((arg) => arg === 'css' || arg === 'js');
	const sides = [
		{ name: 'css', label: 'CSS', dir: 'assets/scss', build: buildCss },
		{ name: 'js', label: 'JS', dir: 'assets/js', build: buildJs },
	].filter((side) => !only || side.name === only);

	if (!args.includes('--watch')) {
		await Promise.all(sides.map((side) => timed(side.label, side.build)));
		return;
	}

	for (const side of sides) {
		const rebuild = rebuilder(side.label, side.build);
		watch(at(side.dir), { recursive: true }, (event, file) => {
			// Skip the JS build's own output.
			if (file && (file === 'min' || file.startsWith(`min${path.sep}`))) {
				return;
			}
			rebuild();
		});
		rebuild();
	}
	console.log(`Watching ${sides.map((side) => side.dir).join(' and ')}`);
}

// Runs only when called directly, so tests can import the functions above. Real paths on
// both sides, so it still runs when called through a symlinked folder.
if (process.argv[1] && realpathSync(process.argv[1]) === realpathSync(fileURLToPath(import.meta.url))) {
	main(process.argv.slice(2)).catch((error) => {
		console.error(error.message);
		process.exitCode = 1;
	});
}
