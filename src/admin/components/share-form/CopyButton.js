import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { useCopyToClipboard } from '@wordpress/compose';
import { Button } from '@bsf/force-ui';
import { Check, Copy } from 'lucide-react';

/**
 * Copies a text, then says so for a moment. Works on http sites too, where
 * the browser's clipboard API is missing.
 *
 * @param {Object}   props        Props.
 * @param {string}   props.text   What to copy.
 * @param {string}   props.label  Button text.
 * @param {Function} props.onCopy Called after copying.
 */
const CopyButton = ( { text, label, onCopy = () => {} } ) => {
	const [ copied, setCopied ] = useState( false );
	const ref = useCopyToClipboard( text, () => {
		setCopied( true );
		onCopy();
		setTimeout( () => setCopied( false ), 2000 );
	} );
	return (
		<Button
			ref={ ref }
			size="sm"
			variant="outline"
			icon={
				copied ? <Check aria-hidden="true" /> : <Copy aria-hidden="true" />
			}
			className="shrink-0"
		>
			{ copied ? __( 'Copied', 'sureforms' ) : label }
		</Button>
	);
};

export default CopyButton;
