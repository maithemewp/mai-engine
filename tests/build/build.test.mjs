// Checks for bin/build.mjs and the files it writes. Run with `npm run test:build`.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import { spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { mkdtemp, readdir, readFile, rm, stat, symlink, writeFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { setTimeout as sleep } from 'node:timers/promises';
import { fileURLToPath } from 'node:url';
import { ROOT, buildJs, cssEntries, jsEntries, namesIn, rebuilder } from '../../bin/build.mjs';

const TEST_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const at = (rel) => path.join(ROOT, rel);

// Lists every file under a folder, recursively, as absolute paths.
const filesIn = async (dir) => (await readdir(dir, { recursive: true, withFileTypes: true }))
	.filter((entry) => entry.isFile())
	.map((entry) => path.join(entry.parentPath, entry.name));

const scssCount = async (dir) => (await readdir(at(dir)))
	.filter((name) => name.endsWith('.scss') && !name.startsWith('_')).length;

test('entries_discover_folders', async () => {
	const entries = await cssEntries();

	assert.deepEqual(entries.find((e) => e.src === 'assets/scss/themes/pure.scss'), { src: 'assets/scss/themes/pure.scss', out: 'assets/css/themes/pure.min.css', rem: true });
	assert.deepEqual(entries.find((e) => e.src === 'assets/scss/plugins/kirki.scss'), { src: 'assets/scss/plugins/kirki.scss', out: 'assets/css/kirki.min.css', rem: true });
	assert.deepEqual(entries.find((e) => e.src === 'assets/scss/editor.scss'), { src: 'assets/scss/editor.scss', out: 'assets/css/editor.min.css', rem: false });

	const expected = 12 + await scssCount('assets/scss/themes') + await scssCount('assets/scss/plugins');
	assert.equal(entries.length, expected);

	const outs = entries.map((e) => e.out);
	assert.equal(new Set(outs).size, outs.length, 'an output path repeats');
});

test('names_skip_partials_and_other_files', async () => {
	const dir = await mkdtemp(path.join(os.tmpdir(), 'mai-names-'));
	try {
		for (const name of ['a.scss', '_p.scss', 'b.txt']) {
			await writeFile(path.join(dir, name), '');
		}
		assert.deepEqual(await namesIn(dir, '.scss'), ['a']);
	} finally {
		await rm(dir, { recursive: true, force: true });
	}
});

test('no_orphan_outputs', async () => {
	// A built file whose source was deleted still ships. Delete the built file too.
	const { plain, blocks } = await jsEntries();
	const outs = new Set([
		...(await cssEntries()).map((e) => at(e.out)),
		...plain.map((src) => at(`assets/js/min/${path.basename(src, '.js')}.min.js`)),
		at(blocks.out),
	]);
	const built = [
		...(await filesIn(at('assets/css'))).filter((file) => file.endsWith('.min.css')),
		...await filesIn(at('assets/js/min')),
	];

	for (const file of built) {
		assert.ok(outs.has(file), `${path.relative(ROOT, file)} has no source`);
	}
});

test('watch_survives_a_failed_build', async (t) => {
	const errors = t.mock.method(console, 'error', () => {});
	t.mock.method(console, 'log', () => {});
	let calls = 0;
	const rebuild = rebuilder('Test', async () => {
		calls++;
		if (calls === 1) {
			throw new Error('broken');
		}
	}, 1);

	rebuild();
	await sleep(20);
	assert.equal(calls, 1);
	assert.match(errors.mock.calls[0].arguments[0], /^Test failed:\nError: broken/);

	rebuild();
	await sleep(20);
	assert.equal(calls, 2);
	assert.equal(errors.mock.callCount(), 1);
});

test('rebuild_leaves_unchanged_files_alone', async (t) => {
	t.mock.method(console, 'log', () => {});
	const file = at('assets/js/min/global.min.js');

	await buildJs();
	const before = (await stat(file)).mtimeMs;
	await buildJs();

	assert.equal((await stat(file)).mtimeMs, before);
});

test('every_output_exists', async () => {
	const { plain, blocks } = await jsEntries();
	const plainOuts = plain.map((src) => `assets/js/min/${path.basename(src, '.js')}.min.js`);
	const outs = [...(await cssEntries()).map((e) => e.out), ...plainOuts, blocks.out];

	assert.equal(plain.length, (await readdir(at('assets/js'))).filter((name) => name.endsWith('.js')).length);

	for (const out of outs) {
		assert.ok(existsSync(at(out)), `missing ${out}`);
	}
});

test('no_bom', async () => {
	for (const file of await filesIn(at('assets/css'))) {
		const head = (await readFile(file)).subarray(0, 3);
		assert.notDeepEqual([...head], [0xef, 0xbb, 0xbf], `${file} starts with a byte-order mark`);
	}
});

test('no_source_maps', async () => {
	assert.ok(!existsSync(at('assets/js/min/blocks.js.map')), 'blocks.js.map still exists');

	for (const file of [...await filesIn(at('assets/js/min')), ...await filesIn(at('assets/css'))]) {
		assert.ok(!(await readFile(file, 'utf8')).includes('sourceMappingURL'), `${file} links a source map`);
	}
});

test('globals_survive', async () => {
	const document = {
		getElementsByTagName: () => [{}],
		querySelectorAll: () => [],
	};
	const context = vm.createContext({ document, window: {} });

	vm.runInContext(await readFile(at('assets/js/min/global.min.js'), 'utf8'), context);

	assert.equal(vm.runInContext('typeof maiToggleAriaValues', context), 'function');
});

test('blocks_run_with_wp_globals_only', async () => {
	const namespaces = [];
	const filters = [];
	const component = () => null;
	const wp = {
		hooks: {
			addFilter: (hook, namespace, callback) => {
				namespaces.push(namespace);
				filters.push({ hook, callback });
			},
		},
		element: { createElement: () => ({}), Fragment: component },
		components: { PanelBody: component, BaseControl: component, ButtonGroup: component, Button: component, SelectControl: component },
		compose: { createHigherOrderComponent: (mapper) => mapper },
		blockEditor: { InspectorControls: component },
		i18n: { __: (text) => text },
	};
	const context = vm.createContext({ wp });
	const code = await readFile(at('assets/js/min/blocks.js'), 'utf8');

	assert.doesNotThrow(() => vm.runInContext(code, context));
	assert.deepEqual(namespaces, [
		'mai-engine/attribute/layout-settings',
		'mai-engine/with-layout-settings',
		'mai-engine/with-max-width-settings',
		'mai-engine/with-spacing-settings',
		'mai-engine/with-margin-settings',
		'mai-engine/add-custom-attributes',
	]);

	// Render each editor wrapper once, so JSX runs too. It must go through wp.element, not React.
	const props = { name: 'core/group', attributes: {}, setAttributes: () => {} };
	for (const { hook, callback } of filters.filter((filter) => filter.hook !== 'blocks.registerBlockType')) {
		assert.doesNotThrow(() => callback(component)(props), hook);
	}
});

test('runs_from_another_folder', async () => {
	assert.equal(ROOT, TEST_ROOT);

	const elsewhere = await mkdtemp(path.join(os.tmpdir(), 'mai-build-'));
	try {
		const run = spawnSync(process.execPath, [at('bin/build.mjs'), 'css'], { cwd: elsewhere, encoding: 'utf8' });
		assert.equal(run.status, 0, run.stderr);
		assert.deepEqual(await readdir(elsewhere), []);
	} finally {
		await rm(elsewhere, { recursive: true, force: true });
	}
});

test('runs_through_a_symlink', async () => {
	// Local sites often load the plugin through a symlinked folder, so the script must still run.
	const elsewhere = await mkdtemp(path.join(os.tmpdir(), 'mai-build-link-'));
	try {
		const link = path.join(elsewhere, 'build.mjs');
		await symlink(at('bin/build.mjs'), link);
		const run = spawnSync(process.execPath, [link, 'js'], { cwd: elsewhere, encoding: 'utf8' });
		assert.equal(run.status, 0, run.stderr);
		assert.match(run.stdout, /JS built in \d+ms/);
	} finally {
		await rm(elsewhere, { recursive: true, force: true });
	}
});

test('browser_target_pinned', async () => {
	const pkg = JSON.parse(await readFile(at('package.json'), 'utf8'));

	assert.equal(pkg.browserslist.length, 1);
	assert.match(pkg.browserslist[0], /^baseline widely available on \d{4}-\d{2}-\d{2}$/);
});
