import { SnackbarList } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';

const CONTEXT = 'tukiflow';

/**
 * Short confirmations that dismiss themselves.
 */
export default function Snackbars() {
	const notices = useSelect(
		( select ) => select( noticesStore ).getNotices( CONTEXT ).filter( ( notice ) => notice.type === 'snackbar' ),
		[]
	);
	const { removeNotice } = useDispatch( noticesStore );

	return (
		<SnackbarList
			className="tf-snackbars"
			notices={ notices }
			onRemove={ ( id ) => removeNotice( id, CONTEXT ) }
		/>
	);
}

/**
 * Show snackbars from any screen.
 *
 * @return {{success: Function, error: Function}} Helpers taking a message.
 */
export function useToast() {
	const { createSuccessNotice, createErrorNotice } = useDispatch( noticesStore );

	return {
		success: ( message ) => createSuccessNotice( message, { type: 'snackbar', context: CONTEXT } ),
		error: ( message ) => createErrorNotice( message, { type: 'snackbar', context: CONTEXT } ),
	};
}
