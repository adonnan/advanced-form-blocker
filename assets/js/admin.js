( function () {
	'use strict';

	function initApiKeyControls() {
		var keyInput = document.getElementById( 'advfb-api-key-field' );
		var toggleBtn = document.getElementById( 'advfb-toggle-key-btn' );
		var regenForm = document.getElementById( 'advfb-regenerate-key-form' );
		var i18n = ( window.advfbAdmin && window.advfbAdmin.i18n ) ? window.advfbAdmin.i18n : {};

		if ( keyInput && toggleBtn ) {
			toggleBtn.addEventListener( 'click', function () {
				var isHidden = 'password' === keyInput.type;
				keyInput.type = isHidden ? 'text' : 'password';
				toggleBtn.textContent = isHidden ? ( i18n.hide || 'Hide' ) : ( i18n.show || 'Show' );
			} );
		}

		if ( regenForm ) {
			regenForm.addEventListener( 'submit', function ( event ) {
				var msg = i18n.confirmKey || 'Regenerating the API key will invalidate the current key. Continue?';
				if ( ! window.confirm( msg ) ) {
					event.preventDefault();
				}
			} );
		}

		var copyButtons = document.querySelectorAll( '[data-advfb-copy]' );
		copyButtons.forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var targetId = button.getAttribute( 'data-advfb-copy' );
				var target = document.getElementById( targetId );
				if ( ! target ) {
					return;
				}

				var value = target.value || target.textContent || '';
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( value ).then( function () {
						var original = i18n.copy || 'Copy';
						button.textContent = i18n.copied || 'Copied!';
						window.setTimeout( function () {
							button.textContent = original;
						}, 1800 );
					} );
				}
			} );
		} );
	}

	function initEmailTester() {
		var input = document.getElementById( 'advfb-test-email-input' );
		var button = document.getElementById( 'advfb-test-email-btn' );
		var resultBox = document.getElementById( 'advfb-test-email-result' );
		var cfg = window.advfbAdmin || {};
		var i18n = cfg.i18n || {};

		if ( ! input || ! button || ! resultBox || ! cfg.ajaxUrl ) {
			return;
		}

		function setResult( className, primaryText, secondaryText ) {
			resultBox.className = 'advfb-test-result ' + className;
			resultBox.textContent = '';

			var strong = document.createElement( 'div' );
			strong.textContent = primaryText;
			resultBox.appendChild( strong );

			if ( secondaryText ) {
				var sub = document.createElement( 'div' );
				sub.className = 'description';
				sub.textContent = secondaryText;
				resultBox.appendChild( sub );
			}
		}

		function runTest() {
			var email = ( input.value || '' ).trim();
			if ( ! email ) {
				setResult( 'is-error', i18n.enterEmail || 'Please enter an email address to test.' );
				return;
			}

			button.disabled = true;
			setResult( '', i18n.testing || 'Checking…' );

			var body = new window.URLSearchParams();
			body.append( 'action', 'advfb_test_email' );
			body.append( 'nonce', cfg.nonce || '' );
			body.append( 'email', email );

			window.fetch( cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			} )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( payload ) {
					if ( ! payload || ! payload.success || ! payload.data ) {
						var errMsg = ( payload && payload.data && payload.data.message ) ? payload.data.message : ( i18n.testError || 'Request failed.' );
						setResult( 'is-error', errMsg );
						return;
					}

					if ( payload.data.blocked ) {
						setResult( 'is-blocked', payload.data.summary, payload.data.message );
					} else {
						setResult( 'is-allowed', payload.data.summary );
					}
				} )
				.catch( function () {
					setResult( 'is-error', i18n.testError || 'Request failed.' );
				} )
				.finally( function () {
					button.disabled = false;
				} );
		}

		button.addEventListener( 'click', runTest );
		input.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				runTest();
			}
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initApiKeyControls();
		initEmailTester();
	} );
}() );
