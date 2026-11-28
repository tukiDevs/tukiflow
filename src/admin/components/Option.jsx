import { useInstanceId } from '@wordpress/compose';

/**
 * Accessible on/off switch.
 *
 * @param {Object}   props
 * @param {boolean}  props.checked  Current value.
 * @param {Function} props.onChange Receives the new value.
 * @param {string}   props.label    Accessible label.
 * @param {boolean}  props.disabled Whether the switch is disabled.
 */
export function Switch( { checked, onChange, label, disabled = false, describedBy } ) {
	return (
		<button
			type="button"
			className="tf-switch"
			role="switch"
			aria-checked={ checked ? 'true' : 'false' }
			aria-label={ label }
			aria-describedby={ describedBy }
			disabled={ disabled }
			onClick={ () => onChange( ! checked ) }
		>
			<span />
		</button>
	);
}

/**
 * One settings row: label and help on the left, a control on the right.
 *
 * Pass `checked` and `onChange` for a switch, or `children` for any other control.
 *
 * @param {Object} props
 */
export default function Option( { label, help, checked, onChange, disabled, children } ) {
	const id = useInstanceId( Option, 'tf-option' );

	return (
		<div className="tf-option">
			<div>
				<span className="tf-option__label" id={ `${ id }-label` }>{ label }</span>
				{ help && <p className="tf-option__help" id={ `${ id }-help` }>{ help }</p> }
			</div>
			<div className="tf-option__control">
				{ children || (
					<Switch
						checked={ !! checked }
						onChange={ onChange }
						label={ label }
						disabled={ disabled }
						describedBy={ help ? `${ id }-help` : undefined }
					/>
				) }
			</div>
		</div>
	);
}
