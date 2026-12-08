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
// The folder is relative to the repo root, or absolute.
export const namesIn = async (dir, ext) => (await readdir(path.resolve(ROOT, dir)))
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
	const old = await readFile(file).catch((error) => {
		if (error.code !== 'ENOENT') {
			throw error;
		}
		return null;
	});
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
		// convertValues is off, so zero lengths keep their unit (`0px` stays `0px`). An `@property`
		// `<length>` initial-value needs its unit, and a bad value silently unregisters the property.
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

// Compiles every stylesheet first and writes only when all of them built, so a failed build
// never leaves a half-updated set. Every failure is reported, not just the first.
export async function buildCss() {
	const compiler = await sass.initAsyncCompiler();
	let results;
	try {
		results = await Promise.allSettled((await cssEntries()).map(async ({ src, out, rem }) => {
			const { css } = await compiler.compileAsync(at(src), {
				style: 'compressed',
				loadPaths: [at('assets/scss')],
				charset: false,
				silenceDeprecations: ['import'],
			});
			const result = await postcss(cssPlugins(rem)).process(css, { from: at(src), to: at(out), map: false });
			for (const warning of result.warnings()) {
				console.warn(`Warning: ${out}: ${warning}`);
			}
			if (result.css.startsWith('\uFEFF')) {
				throw new Error(`${out} starts with a byte-order mark`);
			}
			return { out, css: result.css };
		}));
	} finally {
		await compiler.dispose();
	}
	const failed = results.filter((result) => result.status === 'rejected').map((result) => result.reason);
	if (failed.length) {
		throw new AggregateError(failed, `${failed.length} stylesheet(s) failed`);
	}
	for (const { value } of results) {
		await writeIfChanged(at(value.out), value.css);
	}
}

export async function buildJs() {
	const { plain, blocks } = await jsEntries();
	// Silent, so an error prints once, from the catch. Warnings are printed below.
	const shared = { absWorkingDir: ROOT, minify: true, write: false, logLevel: 'silent' };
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
	const warnings = results.flatMap((result) => result.warnings);
	if (warnings.length) {
		console.warn((await esbuild.formatMessages(warnings, { kind: 'warning' })).join(''));
	}
	for (const file of results.flatMap((result) => result.outputFiles)) {
		await writeIfChanged(file.path, file.contents);
	}
}

// The text to print for a failed build. Sass and esbuild messages already name the file and
// line. Anything else is unexpected, so it gets its stack.
export function describe(error) {
	if (error instanceof AggregateError) {
		return error.errors.map(describe).join('\n\n');
	}
	if (error instanceof sass.Exception || Array.isArray(error?.errors)) {
		return error.message;
	}
	return error?.stack ?? String(error);
}

const timed = async (label, build) => {
	const start = performance.now();
	await build();
	console.log(`${label} built in ${Math.round(performance.now() - start)}ms`);
};

// Runs a build, and reruns it once more if a change came in while it ran. Errors are
// printed, not thrown, so a typo while watching does not stop the watcher.
export function rebuilder(label, build, delay = 100) {
	let timer = null;
	let running = false;
	let again = false;
	const run = async () => {
		if (running) {
			again = true;
			return;
		}
		running = true;
		await timed(label, build).catch((error) => console.error(`${label} failed:\n${describe(error)}`));
		running = false;
		if (again) {
			again = false;
			run();
		}
	};
	// Editors often save in several steps, so wait for changes to settle first.
	return () => {
		clearTimeout(timer);
		timer = setTimeout(run, delay);
	};
}

async function main(args) {
	const unknown = args.filter((arg) => !['css', 'js', '--watch'].includes(arg));
	if (unknown.length) {
		console.error(`Unknown argument: ${unknown.join(' ')}\nUsage: node bin/build.mjs [css|js] [--watch]`);
		process.exitCode = 1;
		return;
	}

	const only = args.find((arg) => arg === 'css' || arg === 'js');
	const sides = [
		{ name: 'css', label: 'CSS', dir: 'assets/scss', build: buildCss },
		{ name: 'js', label: 'JS', dir: 'assets/js', build: buildJs },
	].filter((side) => !only || side.name === only);

	if (!args.includes('--watch')) {
		const results = await Promise.allSettled(sides.map((side) => timed(side.label, side.build)));
		const failed = results.filter((result) => result.status === 'rejected').map((result) => result.reason);
		if (failed.length) {
			throw new AggregateError(failed, 'Build failed');
		}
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
		}).on('error', (error) => {
			console.error(`Stopped watching ${side.dir}:\n${describe(error)}`);
			process.exit(1);
		});
		rebuild();
	}
	console.log(`Watching ${sides.map((side) => side.dir).join(' and ')}`);
}

// Runs only when called directly, so tests can import the functions above. Real paths on
// both sides, so it still runs when called through a symlinked folder.
if (process.argv[1] && realpathSync(process.argv[1]) === realpathSync(fileURLToPath(import.meta.url))) {
	main(process.argv.slice(2)).catch((error) => {
		console.error(describe(error));
		process.exitCode = 1;
	});
}
