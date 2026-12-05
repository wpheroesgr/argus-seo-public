( function() {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function() {
		const runner = document.querySelector( '.argus-seo-history-runner[data-argus-scan]' );

		if ( ! runner ) {
			return;
		}

		let config = {};

		try {
			config = JSON.parse( runner.getAttribute( 'data-argus-scan' ) || '{}' );
		} catch ( error ) {
			return;
		}

		const ajaxUrl = window.ajaxurl || '';
		const startButton = runner.querySelector( '.argus-seo-history-scan-start' );
		const progressWrap = runner.querySelector( '.argus-seo-history-progress' );
		const progressFill = runner.querySelector( '.argus-seo-history-progress-fill' );
		const progressPercent = runner.querySelector( '.argus-seo-history-progress-percent' );
		const progressStatus = runner.querySelector( '.argus-seo-history-progress-status' );

		if ( ! ajaxUrl || ! startButton || ! progressWrap || ! progressFill || ! progressPercent || ! progressStatus ) {
			return;
		}

		let timerId = null;
		let progress = 0;
		let isRunning = false;

		const setProgress = function( value, statusText ) {
			progress = Math.max( 0, Math.min( 100, Number( value ) || 0 ) );
			progressWrap.hidden = false;
			progressFill.style.width = progress + '%';
			progressPercent.textContent = progress + '%';

			if ( statusText ) {
				progressStatus.textContent = statusText;
			}
		};

		const stopTimer = function() {
			if ( timerId ) {
				window.clearInterval( timerId );
				timerId = null;
			}
		};

		const startFakeProgress = function() {
			stopTimer();
			setProgress( 6, config.strings && config.strings.starting ? config.strings.starting : '' );

			timerId = window.setInterval( function() {
				if ( progress < 38 ) {
					setProgress( progress + 8, config.strings && config.strings.starting ? config.strings.starting : '' );
					return;
				}

				if ( progress < 76 ) {
					setProgress( progress + 4, config.strings && config.strings.scanning ? config.strings.scanning : '' );
					return;
				}

				if ( progress < 92 ) {
					setProgress( progress + 2, config.strings && config.strings.finalizing ? config.strings.finalizing : '' );
				}
			}, 260 );
		};

		const runScan = async function() {
			if ( isRunning ) {
				return;
			}

			isRunning = true;
			startButton.disabled = true;
			startButton.textContent = config.strings && config.strings.running ? config.strings.running : startButton.textContent;
			startFakeProgress();

			try {
				const body = new URLSearchParams();

				body.set( 'action', config.action || '' );
				body.set( 'nonce', config.nonce || '' );
				const aiConsent = runner.querySelector( '.argus-seo-scan-ai-consent' );
				body.set( 'allow_ai', aiConsent && aiConsent.checked ? '1' : '0' );

				const response = await fetch( ajaxUrl, {
					method: 'POST',
					headers: {
						'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
					},
					body: body.toString(),
					credentials: 'same-origin',
				} );

				const result = await response.json();

				if ( ! response.ok || ! result || ! result.success || ! result.data ) {
					throw new Error( result && result.data && result.data.message ? result.data.message : '' );
				}

				stopTimer();
				setProgress( 100, result.data.message || ( config.strings && config.strings.complete ? config.strings.complete : '' ) );

				window.setTimeout( function() {
					window.location.assign( result.data.selected_url || window.location.href );
				}, 500 );
			} catch ( error ) {
				stopTimer();
				setProgress( 0, error && error.message ? error.message : ( config.strings && config.strings.error ? config.strings.error : '' ) );
				startButton.disabled = false;
				startButton.textContent = config.strings && config.strings.button ? config.strings.button : 'Scan now';
				isRunning = false;
			}
		};

		startButton.addEventListener( 'click', runScan );
	} );
}() );
