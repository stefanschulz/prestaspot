( function ( wp ) {
    const { createElement, createRoot, render, useState, useEffect } = wp.element;
    const { ColorPalette } = wp.components;

    // input stays type="text" (not "hidden") so the reset-button script in
    // settings-page.js still finds and drives it; only visually hidden here.
    function mount( input ) {
        const wrapper = document.createElement( 'div' );
        wrapper.className = 'prestaspot-color-palette';
        input.insertAdjacentElement( 'afterend', wrapper );
        // Not every WordPress gives its buttons type="button" (6.4 doesn't): don't submit the form.
        wrapper.addEventListener( 'click', function ( event ) {
            if ( event.target.closest( 'button' ) ) {
                event.preventDefault();
            }
        } );

        function App() {
            const [ color, setColor ] = useState( input.value );

            // Hide the text field only once the picker is really there.
            useEffect( function () {
                input.classList.add( 'prestaspot-color-input--enhanced' );
            }, [] );

            useEffect( function () {
                function syncFromInput() {
                    setColor( input.value );
                }
                input.addEventListener( 'change', syncFromInput );
                return function () {
                    input.removeEventListener( 'change', syncFromInput );
                };
            }, [] );

            function onChange( value ) {
                const next = value || '';
                input.value = next;
                input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
                setColor( next );
            }

            return createElement( ColorPalette, {
                colors: window.prestaspotColorPicker.colors,
                value: color,
                onChange: onChange,
                clearable: false,
            } );
        }

        if ( createRoot ) {
            createRoot( wrapper ).render( createElement( App ) );
        } else {
            render( createElement( App ), wrapper );
        }
    }

    document.addEventListener( 'DOMContentLoaded', function () {
        ( window.prestaspotColorPicker.fields || [] ).forEach( function ( id ) {
            const input = document.getElementById( id );
            if ( input ) {
                try {
                    mount( input );
                } catch ( error ) {
                    window.console.error( error ); // the text field stays usable
                }
            }
        } );
    } );
} )( window.wp );
