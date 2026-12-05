( function() {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function() {
		const modeSliders = Array.from( document.querySelectorAll( '.argus-seo-mode-slider' ) );

		modeSliders.forEach( function( slider ) {
			const options = Array.from( slider.querySelectorAll( '.argus-seo-mode-slider-option' ) );
			const detail = slider.parentElement ? slider.parentElement.querySelector( '.argus-seo-mode-slider-detail' ) : null;
			const settingsPage = document.querySelector( '.argus-seo-settings-page' );

			const syncModeSummary = function( card ) {
				if ( ! settingsPage || ! card ) {
					return;
				}

				const labelNodes = settingsPage.querySelectorAll( '.argus-seo-selected-mode-label' );
				const descriptionNodes = settingsPage.querySelectorAll( '.argus-seo-selected-mode-description' );
				const detailNodes = settingsPage.querySelectorAll( '.argus-seo-selected-mode-detail' );
				const speedNodes = settingsPage.querySelectorAll( '.argus-seo-selected-mode-speed' );
				const aiNodes = settingsPage.querySelectorAll( '.argus-seo-selected-mode-ai' );
				const bestForNodes = settingsPage.querySelectorAll( '.argus-seo-selected-mode-best-for' );

				labelNodes.forEach( function( node ) {
					node.textContent = card.getAttribute( 'data-label' ) || '';
				} );
				descriptionNodes.forEach( function( node ) {
					node.textContent = card.getAttribute( 'data-description' ) || '';
				} );
				detailNodes.forEach( function( node ) {
					node.textContent = card.getAttribute( 'data-detail' ) || '';
				} );
				speedNodes.forEach( function( node ) {
					node.textContent = card.getAttribute( 'data-speed' ) || '';
				} );
				aiNodes.forEach( function( node ) {
					node.textContent = card.getAttribute( 'data-ai-usage' ) || '';
				} );
				bestForNodes.forEach( function( node ) {
					node.textContent = card.getAttribute( 'data-best-for' ) || '';
				} );
			};

			const syncSelection = function() {
				options.forEach( function( option ) {
					const input = option.querySelector( 'input[type="radio"]' );
					const card = option.querySelector( '.argus-seo-mode-slider-card' );
					const isSelected = !! input && input.checked;

					if ( card ) {
						card.classList.toggle( 'is-selected', isSelected );
					}

					if ( isSelected && detail && card ) {
						detail.textContent = card.getAttribute( 'data-detail' ) || '';
						syncModeSummary( card );
					}
				} );
			};

			options.forEach( function( option ) {
				const input = option.querySelector( 'input[type="radio"]' );

				if ( ! input ) {
					return;
				}

				input.addEventListener( 'change', syncSelection );
				option.addEventListener( 'click', function() {
					window.requestAnimationFrame( syncSelection );
				} );
			} );

			syncSelection();
		} );

		const providerSelectors = Array.from( document.querySelectorAll( '.argus-seo-provider-route-selector' ) );

		providerSelectors.forEach( function( selector ) {
			const hiddenInput = selector.querySelector( '.argus-seo-provider-route-value' );
			const modeInputs = Array.from( selector.querySelectorAll( 'input[name="argus_panoptes_provider_route_mode"]' ) );
			const manualWrap = selector.querySelector( '.argus-seo-provider-route-manual' );
			const manualSelect = selector.querySelector( '.argus-seo-provider-route-manual-select' );

			if ( ! hiddenInput || ! modeInputs.length || ! manualWrap || ! manualSelect ) {
				return;
			}

			const syncProviderRoute = function() {
				const selectedMode = modeInputs.find( function( input ) {
					return input.checked;
				} );
				const modeValue = selectedMode ? selectedMode.value : 'auto';

				if ( 'manual' === modeValue ) {
					manualWrap.hidden = false;
					hiddenInput.value = manualSelect.value || 'chatgpt';
					return;
				}

				manualWrap.hidden = true;
				hiddenInput.value = 'auto';
			};

			modeInputs.forEach( function( input ) {
				input.addEventListener( 'change', syncProviderRoute );
			} );

			manualSelect.addEventListener( 'change', syncProviderRoute );
			syncProviderRoute();
		} );

		const wizard = document.querySelector( '.argus-seo-import-wizard[data-argus-import]' );

		if ( ! wizard ) {
			return;
		}

		let config = {};

		try {
			config = JSON.parse( wizard.getAttribute( 'data-argus-import' ) || '{}' );
		} catch ( error ) {
			return;
		}

		const startButton = wizard.querySelector( '.argus-seo-import-start' );
		const resetButton = wizard.querySelector( '.argus-seo-import-reset' );
		const sourceSelect = wizard.querySelector( '.argus-seo-import-source' );
		const progressWrap = wizard.querySelector( '.argus-seo-import-progress' );
		const progressFill = wizard.querySelector( '.argus-seo-import-progress-fill' );
		const progressPercent = wizard.querySelector( '.argus-seo-import-progress-percent' );
		const progressStatus = wizard.querySelector( '.argus-seo-import-progress-status' );
		const summaryWrap = wizard.querySelector( '.argus-seo-import-summary' );
		const totalValue = wizard.querySelector( '.argus-seo-import-total' );
		const processedValue = wizard.querySelector( '.argus-seo-import-processed' );
		const remainingValue = wizard.querySelector( '.argus-seo-import-remaining' );
		const messageNode = wizard.querySelector( '.argus-seo-import-message' );
		const steps = Array.from( wizard.querySelectorAll( '.argus-seo-import-step' ) );

		if ( ! startButton || ! resetButton || ! sourceSelect || ! progressWrap || ! progressFill || ! progressPercent || ! progressStatus || ! summaryWrap || ! totalValue || ! processedValue || ! remainingValue || ! messageNode ) {
			return;
		}

		const ajaxUrl = window.ajaxurl || '';
		let isRunning = false;
		let importState = {
			total: 0,
			processed: 0,
			sourceLabel: '',
		};

		const setStepState = function( activeIndex, isComplete ) {
			steps.forEach( function( step, index ) {
				step.classList.toggle( 'is-done', isComplete ? index <= 2 : index < activeIndex );
				step.classList.toggle( 'is-active', ! isComplete && index === activeIndex );
			} );
		};

		const updateProgress = function( percent, statusText ) {
			const safePercent = Math.max( 0, Math.min( 100, Number( percent ) || 0 ) );

			progressWrap.hidden = false;
			summaryWrap.hidden = false;
			progressFill.style.width = safePercent + '%';
			progressPercent.textContent = safePercent + '%';
			progressStatus.textContent = statusText || '';
		};

		const updateSummary = function( payload ) {
			totalValue.textContent = String( importState.total || 0 );
			processedValue.textContent = String( importState.processed || 0 );
			remainingValue.textContent = String( payload.remaining || 0 );
			messageNode.textContent = payload.message || '';
		};

		const setRunningState = function( running ) {
			isRunning = !! running;
			startButton.disabled = isRunning;
			sourceSelect.disabled = isRunning;
			resetButton.disabled = isRunning;
		};

		const resetWizard = function() {
			setRunningState( false );
			resetButton.disabled = true;
			progressWrap.hidden = true;
			summaryWrap.hidden = true;
			progressFill.style.width = '0%';
			progressPercent.textContent = '0%';
			progressStatus.textContent = config.strings && config.strings.starting ? config.strings.starting : '';
			totalValue.textContent = '0';
			processedValue.textContent = '0';
			remainingValue.textContent = '0';
			messageNode.textContent = '';
			importState = {
				total: 0,
				processed: 0,
				sourceLabel: '',
			};
			setStepState( 0, false );
		};

		const runBatch = async function( cursor ) {
			const body = new URLSearchParams();

			body.set( 'action', config.action || '' );
			body.set( 'nonce', config.nonce || '' );
			body.set( 'source', sourceSelect.value );
			body.set( 'cursor', String( cursor ) );
			body.set( 'batch_size', String( config.batchSize || 20 ) );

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

			return result.data;
		};

		const runImport = async function() {
			if ( isRunning || ! ajaxUrl ) {
				return;
			}

			setRunningState( true );
			resetButton.disabled = true;
			setStepState( 1, false );
			updateProgress( 3, config.strings && config.strings.working ? config.strings.working : '' );
			summaryWrap.hidden = false;
			messageNode.textContent = config.strings && config.strings.starting ? config.strings.starting : '';

			try {
				let cursor = 0;

				while ( true ) {
					const payload = await runBatch( cursor );
					const nextCursor = Number( payload.cursor ) || 0;
					const batchImported = Number( payload.imported_now ) || 0;
					const remaining = Number( payload.remaining ) || 0;

					if ( ! importState.total ) {
						importState.total = Number( payload.total_found ) || batchImported + remaining;
						importState.sourceLabel = payload.source_label || '';
					}

					importState.processed += batchImported;

					if ( importState.total < importState.processed + remaining ) {
						importState.total = importState.processed + remaining;
					}

					payload.message = payload.is_complete
						? (
							importState.total > 0
								? 'Import complete. Panoptes synchronized ' + String( importState.processed ) + ' entries from ' + ( importState.sourceLabel || 'the selected source' ) + '.'
								: 'Panoptes did not find any metadata to import from ' + ( importState.sourceLabel || 'the selected source' ) + '.'
						)
						: (
							'Imported ' + String( importState.processed ) + ' of ' + String( importState.total ) + ' entries so far. ' + String( remaining ) + ' still remain.'
						);

					updateSummary( payload );
					updateProgress(
						importState.total > 0 && ! payload.is_complete ? Math.round( ( importState.processed / importState.total ) * 100 ) : 100,
						payload.message
					);

					// Neither an import nor a higher cursor means the next request would repeat this one.
					if ( ! payload.is_complete && batchImported <= 0 && nextCursor <= cursor ) {
						throw new Error( config.strings && config.strings.error ? config.strings.error : '' );
					}

					cursor = Math.max( cursor, nextCursor );

					if ( payload.is_complete ) {
						setStepState( 2, true );
						setRunningState( false );
						resetButton.disabled = false;
						break;
					}
				}
			} catch ( error ) {
				setRunningState( false );
				resetButton.disabled = false;
				setStepState( 1, false );
				updateProgress( 0, config.strings && config.strings.error ? config.strings.error : '' );
				messageNode.textContent = error && error.message ? error.message : ( config.strings && config.strings.error ? config.strings.error : '' );
			}
		};

		startButton.addEventListener( 'click', function() {
			runImport();
		} );

		resetButton.addEventListener( 'click', function() {
			resetWizard();
		} );

		resetWizard();
	} );
}() );

/* Settings workspace: status index scrollspy and unsaved-changes save bar (1.3.0). */
( function() {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function() {
		const index = document.querySelector( '.argus-settings-index' );
		const form = document.querySelector( '.argus-seo-settings-form' );
		const bar = document.querySelector( '.argus-settings-savebar' );

		if ( index ) {
			const links = Array.from( index.querySelectorAll( 'a[href^="#"]' ) );
			const sections = links
				.map( function( link ) {
					return document.getElementById( link.getAttribute( 'href' ).slice( 1 ) );
				} )
				.filter( Boolean );
			const narrow = window.matchMedia( '(max-width: 1100px)' );

			const setCurrent = function( id ) {
				links.forEach( function( link ) {
					const active = link.getAttribute( 'href' ) === '#' + id;
					if ( active ) {
						link.setAttribute( 'aria-current', 'true' );
						if ( narrow.matches ) {
							link.scrollIntoView( { block: 'nearest', inline: 'nearest' } );
						}
					} else {
						link.removeAttribute( 'aria-current' );
					}
				} );
			};

			if ( 'IntersectionObserver' in window && sections.length ) {
				const visible = new Map();
				const observer = new IntersectionObserver(
					function( entries ) {
						entries.forEach( function( entry ) {
							visible.set( entry.target.id, entry.isIntersecting ? entry.boundingClientRect.top : null );
						} );
						// The highest section still on screen is the one being read.
						let current = null;
						let best = Infinity;
						visible.forEach( function( top, id ) {
							if ( null !== top && Math.abs( top ) < best ) {
								best = Math.abs( top );
								current = id;
							}
						} );
						if ( current ) {
							setCurrent( current );
						}
					},
					{ rootMargin: '-15% 0px -55% 0px' }
				);
				sections.forEach( function( section ) {
					observer.observe( section );
				} );
			}

			links.forEach( function( link ) {
				link.addEventListener( 'click', function() {
					const target = document.getElementById( link.getAttribute( 'href' ).slice( 1 ) );
					setCurrent( link.getAttribute( 'href' ).slice( 1 ) );
					if ( target ) {
						// Move focus with the jump so keyboard users continue inside the section.
						window.setTimeout( function() {
							target.focus( { preventScroll: true } );
						}, 0 );
					}
				} );
			} );
		}

		if ( form && bar ) {
			const note = bar.querySelector( '.argus-settings-savebar__note' );
			const original = note ? note.textContent : '';
			let dirty = false;

			const markDirty = function( event ) {
				// Controls tied to the separate connection-test forms do not belong to this save.
				if ( dirty || ( event.target && event.target.form && event.target.form !== form ) ) {
					return;
				}
				dirty = true;
				bar.classList.add( 'is-dirty' );
				if ( note ) {
					note.textContent = note.getAttribute( 'data-dirty-text' ) || original;
				}
			};

			form.addEventListener( 'input', markDirty );
			form.addEventListener( 'change', markDirty );
			form.addEventListener( 'submit', function() {
				dirty = false;
			} );
			window.addEventListener( 'beforeunload', function( event ) {
				if ( dirty ) {
					event.preventDefault();
					event.returnValue = '';
				}
			} );
		}
	} );
}() );
