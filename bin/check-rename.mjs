#!/usr/bin/env node
/**
 * Follows the README's own rename table on a copy of this repo, then loads the result.
 *
 * Renaming is the first thing every build does with this scaffold. Until 1.0.0 the documented
 * steps missed the autoloader's double-backslashed namespace, and the renamed plugin loaded
 * nothing. Reading the table from the README means the instructions themselves are tested.
 *
 * Exit 0 = the renamed plugin loads and no old name is left; 1 = it does not.
 */

import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const BINARY = /\.(png|jpe?g|gif|webp|avif|ico|woff2?)$/i;

const table = readFileSync( join( ROOT, 'README.md' ), 'utf8' ).split( '| Find | Replace with |' )[ 1 ] || '';
const steps = [];
for ( const line of table.split( '\n' ).slice( 2 ) ) {
	const row = line.match( /^\s*\| `([^`]+)` \| `([^`]+)` \|/ );
	if ( ! row ) {
		break;
	}
	steps.push( [ row[ 1 ], row[ 2 ] ] );
}
if ( steps.length !== 5 ) {
	console.error( `Expected five rename steps in README.md, found ${ steps.length }.` );
	process.exit( 1 );
}

const rename = ( text ) => steps.reduce( ( t, [ from, to ] ) => t.split( from ).join( to ), text );
const files = execFileSync( 'git', [ 'ls-files' ], { cwd: ROOT, encoding: 'utf8' } ).split( '\n' ).filter( Boolean );
const copy = mkdtempSync( join( tmpdir(), 'rename-check-' ) );
const problems = [];

try {
	for ( const file of files ) {
		const target = join( copy, rename( file ) );
		mkdirSync( dirname( target ), { recursive: true } );
		if ( BINARY.test( file ) ) {
			continue;
		}
		const text = rename( readFileSync( join( ROOT, file ), 'utf8' ) );
		writeFileSync( target, text );
		text.split( '\n' ).forEach( ( line, i ) => {
			if ( /ajr[-_]starter[-_]core|StarterCore|AJR Starter Core/i.test( line ) ) {
				problems.push( `${ rename( file ) }:${ i + 1 } still has the old name: ${ line.trim() }` );
			}
		} );
	}

	const main = JSON.stringify( join( copy, rename( 'ajr-starter-core.php' ) ) );
	const wanted = JSON.stringify( rename( 'AJR\\StarterCore\\Core\\Plugin' ) );
	const php = `<?php
define( 'ABSPATH', __DIR__ );
function get_file_data( $f, $h ) { return array_map( fn() => '1', $h ); }
function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_dir_url( $f ) { return 'https://example.test/'; }
function plugin_basename( $f ) { return basename( $f ); }
function add_action() {}
function register_activation_hook() {}
function register_deactivation_hook() {}
require ${ main };
echo class_exists( ${ wanted } ) ? 'loaded' : 'not loaded';`;
	const boot = join( copy, 'rename-check-boot.php' );
	writeFileSync( boot, php );
	const result = execFileSync( 'php', [ boot ], { encoding: 'utf8' } ).trim();
	if ( result !== 'loaded' ) {
		problems.push( `the renamed plugin does not load its classes: ${ result }` );
	}
} catch ( error ) {
	problems.push( String( error.message ) );
} finally {
	rmSync( copy, { recursive: true, force: true } );
}

if ( problems.length ) {
	console.error( problems.join( '\n' ) );
	process.exit( 1 );
}
console.log( `Rename check: ${ files.length } files, five steps, the renamed plugin loads.` );
