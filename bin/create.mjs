// Scaffolds a Mai child theme, its Mai Engine config and its theme stylesheet.
//
//   npm run create -- --name=themename
//   npm run create -- --name=themename --composer
import { copyFileSync, existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parseArgs } from 'node:util';
import { buildCss, describe } from './build.mjs';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const at = (rel) => path.join(ROOT, rel);

const colors = {
	red: '\x1b[31m',
	green: '\x1b[32m',
	blue: '\x1b[36m',
};
const say = (color, message) => console.log(color, message);

const styleCss = (theme) => `/**
 * Theme Name:       ${theme.name}
 * Theme URI:        https://bizbudding.com/mai-theme/
 * Description:      ${theme.name} child theme for the Genesis Framework.
 * Author:           BizBudding
 * Author URI:       https://bizbudding.com/
 * Version:          2.0.0
 * Text Domain:      ${theme.slug}
 * Template:         genesis
 * Template Version: ${theme.templateVersion}
 * License:          GPL-2.0-or-later
 * License URI:      http://www.gnu.org/licenses/gpl-2.0.html
 */
`;

const functionsPhp = (theme) => `<?php

/**
 * ${theme.name} theme.
 *
 * @package   ${theme.namespace}
 * @link      https://bizbudding.com/
 * @author    BizBudding
 * @copyright Copyright © 2020 BizBudding
 * @license   GPL-2.0-or-later
 */

require_once __DIR__ . '/vendor/autoload.php';

/**********************************
 * Add your customizations below! *
 **********************************/
`;

const composerJson = (theme) => `{
    "name": "maithemewp/${theme.slug}",
    "authors": [
        {
            "name": "BizBudding",
            "email": "team@bizbudding.com"
        }
    ],
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/maithemewp/mai-installer"
        }
    ],
    "require": {
        "maithemewp/mai-installer": "dev-master"
    },
    "replace": {
        "afragen/wp-dependency-installer": "*"
    },
    "config": {
        "preferred-install": {
            "*": "dist"
        },
        "sort-order": true
    },
    "minimum-stability": "dev"
}`;

const gitIgnore = () => `*.lock
LICENSE
vendor/**/*.md
vendor/**/*.json
*test*
!vendor
`;

const configPhp = () => `<?php
/**
 * Mai Engine.
 *
 * @package   BizBudding\\MaiEngine
 * @link      https://bizbudding.com
 * @author    BizBudding
 * @copyright Copyright © 2020 BizBudding
 * @license   GPL-2.0-or-later
 */

return [];
`;

// The installed Genesis version, or null when Genesis is not next to this plugin.
function genesisVersion() {
	try {
		const css = readFileSync(at('../../themes/genesis/style.css'), 'utf8');

		return css.match(/^[ \t*]*Version:\s*(\S+)/m)?.[1] ?? null;
	} catch {
		return null;
	}
}

async function main() {
	const { values } = parseArgs({
		options: {
			name: { type: 'string' },
			composer: { type: 'boolean', default: false },
		},
	});

	if (!values.name) {
		say(colors.red, 'Error: --name argument required.');
		process.exitCode = 1;
		return;
	}

	if (!/^[a-z0-9-]+$/.test(values.name)) {
		say(colors.red, 'Error: --name may only use lowercase letters, numbers and hyphens.');
		process.exitCode = 1;
		return;
	}

	const genesis = genesisVersion();
	const capitalized = values.name.charAt(0).toUpperCase() + values.name.slice(1);
	const theme = {
		name: `Mai ${capitalized}`,
		namespace: `BizBudding\\Mai${capitalized}`,
		slug: `mai-${values.name}`,
		dir: at(`../../themes/mai-${values.name}`),
		config: at(`config/${values.name}.php`),
		scss: at(`assets/scss/themes/${values.name}.scss`),
		templateVersion: genesis ?? '3.4.0',
	};

	if (existsSync(theme.dir)) {
		say(colors.red, `Error: "${theme.dir}" directory already exists.`);
		process.exitCode = 1;
		return;
	}

	if (!genesis) {
		say(colors.blue, 'Note: Genesis not found next to this plugin, so the theme uses Template Version 3.4.0.');
	}

	if (!existsSync(theme.config)) {
		writeFileSync(theme.config, configPhp());
		say(colors.green, 'Success: Created theme PHP config file.');
	}

	if (!existsSync(theme.scss)) {
		writeFileSync(theme.scss, '');
		say(colors.green, 'Success: Created theme SCSS file.');
	}

	mkdirSync(theme.dir);
	writeFileSync(path.join(theme.dir, 'style.css'), styleCss(theme));
	writeFileSync(path.join(theme.dir, 'functions.php'), functionsPhp(theme));
	writeFileSync(path.join(theme.dir, 'composer.json'), composerJson(theme));
	writeFileSync(path.join(theme.dir, '.gitignore'), gitIgnore());
	copyFileSync(at('assets/img/screenshot.png'), path.join(theme.dir, 'screenshot.png'));
	say(colors.green, 'Success: Created theme directory and files.');

	if (values.composer) {
		say(colors.blue, 'Running composer install...');
		execFileSync('composer', ['install'], { cwd: theme.dir, stdio: 'inherit' });
		say(colors.green, 'Success: Installed composer packages.');
	}

	await buildCss();

	say(colors.green, `Success: Finished creating ${theme.name} theme.`);
}

main().catch((error) => {
	console.error(describe(error));
	process.exitCode = 1;
});
