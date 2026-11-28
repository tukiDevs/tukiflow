import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

import { config } from '../data.js';
import { useToast } from './Snackbars.jsx';

const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

/**
 * Settings in `draft` that differ from `base`.
 *
 * @param {Object} draft Edited settings.
 * @param {Object} base  Settings the edits started from.
 * @return {Object} Changed keys and their new values.
 */
function diff( draft, base ) {
	return Object.keys( draft ).reduce( ( changes, key ) => {
		if ( ! same( draft[ key ], base[ key ] ) ) {
			changes[ key ] = draft[ key ];
		}
		return changes;
	}, {} );
}

/**
 * Edit plugin settings with an explicit save.
 *
 * Tracks unsaved changes and warns before leaving with them. Saves send only
 * the changed fields with the values they started from, so changes made
 * elsewhere (for example in the Customizer) are kept. If the same field was
 * changed in both places, `conflict` lists it and nothing is saved until the
 * user picks a version.
 *
 * @return {Object} Settings state and actions.
 */
export default function useSettings() {
	const [ saved, setSaved ] = useState( config.settings || {} );
	const [ draft, setDraft ] = useState( config.settings || {} );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ conflict, setConflict ] = useState( null );
	const toast = useToast();

	const dirty = ! same( saved, draft );

	// Read by the focus listener without re-binding it on every keystroke.
	const latest = useRef();
	latest.current = { saved, draft, saving };

	useEffect( () => {
		if ( ! dirty ) {
			return undefined;
		}

		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};

		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	/**
	 * Take settings saved elsewhere as the new starting point, keeping the
	 * user's own edits. Edits to fields that also changed elsewhere are flagged.
	 *
	 * @param {Object} server Current settings from the server.
	 */
	const rebase = useCallback( ( server ) => {
		const { saved: base, draft: current } = latest.current;
		const changes = diff( current, base );
		const clashes = Object.keys( changes ).filter( ( key ) => ! same( server[ key ], base[ key ] ) && ! same( server[ key ], changes[ key ] ) );

		setSaved( server );
		if ( clashes.length ) {
			// Keep the user's starting values for the clashing fields until they choose.
			setConflict( { keys: clashes, server } );
			setSaved( { ...server, ...Object.fromEntries( clashes.map( ( key ) => [ key, base[ key ] ] ) ) } );
		}
		setDraft( { ...server, ...changes } );
	}, [] );

	// Pick up changes saved in another tab or in the Customizer.
	useEffect( () => {
		const refresh = async () => {
			if ( document.visibilityState !== 'visible' || latest.current.saving ) {
				return;
			}
			try {
				const server = await apiFetch( { url: config.apiUrl } );
				if ( ! same( server, latest.current.saved ) ) {
					rebase( server );
				}
			} catch {
				// Offline or logged out: the next save reports it.
			}
		};

		document.addEventListener( 'visibilitychange', refresh );
		window.addEventListener( 'focus', refresh );
		return () => {
			document.removeEventListener( 'visibilitychange', refresh );
			window.removeEventListener( 'focus', refresh );
		};
	}, [ rebase ] );

	const update = useCallback( ( patch ) => setDraft( ( current ) => ( { ...current, ...patch } ) ), [] );

	const discard = useCallback( () => {
		const base = conflict ? conflict.server : saved;
		setSaved( base );
		setDraft( base );
		setError( null );
		setConflict( null );
	}, [ saved, conflict ] );

	const save = useCallback( async ( force = false ) => {
		const changes = diff( draft, saved );
		const base = Object.fromEntries( Object.keys( changes ).map( ( key ) => [ key, saved[ key ] ] ) );

		setSaving( true );
		setError( null );

		try {
			const updated = await apiFetch( { url: config.apiUrl, method: 'POST', data: { changes, base, force } } );
			setSaved( updated );
			setDraft( updated );
			setConflict( null );
			toast.success( __( 'Settings saved.', 'tukiflow-direct-checkout-woocommerce' ) );
		} catch ( err ) {
			if ( err?.code === 'tfdc_settings_conflict' && err.data?.settings ) {
				setConflict( { keys: err.data.conflicts || [], server: err.data.settings } );
			} else {
				setError( err?.message || __( 'Your settings could not be saved. Please try again.', 'tukiflow-direct-checkout-woocommerce' ) );
			}
		} finally {
			setSaving( false );
		}
	}, [ draft, saved, toast ] );

	/** Resolve a conflict with the values saved elsewhere, keeping other edits. */
	const takeTheirs = useCallback( () => {
		if ( ! conflict ) {
			return;
		}
		const changes = diff( draft, saved );
		conflict.keys.forEach( ( key ) => delete changes[ key ] );
		setSaved( conflict.server );
		setDraft( { ...conflict.server, ...changes } );
		setConflict( null );
	}, [ conflict, draft, saved ] );

	/** Resolve a conflict by saving this screen's values over the others. */
	const keepMine = useCallback( () => save( true ), [ save ] );

	return { settings: draft, update, dirty, saving, error, conflict, save: () => save(), discard, takeTheirs, keepMine };
}
