import { store, getContext, getElement } from '@wordpress/interactivity';

/**
 * A request to the server with WordPress's own `wp.apiFetch` (so its nonce and any `apiFetch.use()` middleware apply), answering with
 * the `Response` like `fetch()` does: an error status comes back as a Response too, so callers keep checking `response.ok`. Falls back
 * to `fetch()` when `wp.apiFetch` is not loaded.
 *
 * @param {string|URL} url       Where to.
 * @param {Object}     [options] What `fetch()` takes.
 * @return {Promise<Response>} The server's answer.
 */
const restFetch = ( url, options = {} ) => {
	const apiFetch = window.wp?.apiFetch;
	if ( ! apiFetch ) {
		return window.fetch( url, options );
	}
	return apiFetch( { ...options, url: String( url ), parse: false } ).catch(
		( error ) => {
			if ( error instanceof Response ) {
				return error;
			}
			throw error;
		}
	);
};

function toMysqlUtc( localDatetime ) {
	if ( ! localDatetime ) {
		return '';
	}
	const d = new Date( localDatetime );
	if ( Number.isNaN( d.getTime() ) ) {
		return '';
	}
	return d.toISOString().replace( 'T', ' ' ).slice( 0, 19 );
}

function syncWizardUi( root, step, stepCount ) {
	if ( ! root ) {
		return;
	}
	const form = root.querySelector( '.clanbite-event-create-form__form' );
	if ( form ) {
		form.dataset.activeStep = String( step );
	}

	const tabs = root.querySelectorAll(
		'.clanbite-event-create-form__tab[data-event-tab]'
	);
	tabs.forEach( ( tab ) => {
		const n = Number( tab.getAttribute( 'data-event-tab' ) );
		const isActive = n === step;
		const isComplete = n < step;
		const isUpcoming = n > step;
		tab.classList.toggle( 'is-active', isActive );
		tab.classList.toggle( 'is-complete', isComplete );
		tab.classList.toggle( 'is-upcoming', isUpcoming );
		tab.setAttribute( 'aria-selected', isActive ? 'true' : 'false' );
		tab.tabIndex = isActive ? 0 : -1;
		tab.disabled = n > step;
	} );

	for ( let n = 1; n <= stepCount; n++ ) {
		const panel = root.querySelector( `[data-event-step="${ n }"]` );
		if ( panel ) {
			panel.hidden = n !== step;
		}
	}
}

/**
 * Build REST URL with _wpnonce query arg. WordPress accepts this when cookie-auth POSTs
 * miss or strip the X-WP-Nonce header (some hosts/proxies); see rest_cookie_check_errors().
 *
 * @param {string} restUrl REST endpoint URL.
 * @param {string} nonce   Value from wp_create_nonce( 'wp_rest' ).
 * @return {string} The REST URL with the nonce added as a query argument.
 */
function restUrlWithNonceQuery( restUrl, nonce ) {
	const raw = restUrl || '';
	const n = String( nonce );
	try {
		const u = raw.startsWith( 'http' )
			? new URL( raw )
			: new URL( raw.replace( /^\/+/, '' ), window.location.origin );
		u.searchParams.set( '_wpnonce', n );
		return u.toString();
	} catch {
		const sep = raw.includes( '?' ) ? '&' : '?';
		return `${ raw }${ sep }_wpnonce=${ encodeURIComponent( n ) }`;
	}
}

function syncModeUi( root, mode ) {
	if ( ! root ) {
		return;
	}
	const virtualFields = root.querySelectorAll(
		'.clanbite-event-create-form__field--virtual'
	);
	const addressFields = root.querySelectorAll(
		'.clanbite-event-create-form__field--address'
	);

	virtualFields.forEach( ( el ) => {
		el.hidden = mode !== 'virtual';
	} );
	addressFields.forEach( ( el ) => {
		el.hidden = mode === 'virtual';
	} );

	const vurl = root.querySelector(
		'.clanbite-event-create-form__input-vurl'
	);
	if ( vurl ) {
		if ( mode === 'virtual' ) {
			vurl.setAttribute( 'required', 'required' );
		} else {
			vurl.removeAttribute( 'required' );
		}
	}
}

const { state, actions } = store( 'clanbite-event-create-form', {
	callbacks: {
		init() {
			const { ref } = getElement();
			const root = ref?.closest( '.clanbite-event-create-form' );
			if ( ! root ) {
				return;
			}
			const context = getContext();
			context._clanbiteFormRoot = root;
			state.root = root;
			state.stepCount = Number( context.stepCount ) || 4;

			const modeSelect = root.querySelector(
				'.clanbite-event-create-form__input-mode'
			);
			state.mode = modeSelect?.value || 'in_person';
			syncModeUi( root, state.mode );
			syncWizardUi( root, state.step, state.maxStep() );
		},
	},
	state: {
		root: null,
		step: 1,
		stepCount: 4,
		mode: 'in_person',
		isSubmitting: false,
		message: '',
		messageType: 'info',
		maxStep() {
			const total = Number( state.stepCount );
			return total > 0 ? total : 1;
		},
		get canGoNext() {
			return state.step < state.maxStep();
		},
		get canGoBack() {
			return state.step > 1;
		},
		get isVirtual() {
			return state.mode === 'virtual';
		},
		get isSubmittingNow() {
			return Boolean( state.isSubmitting );
		},
		get hasMessage() {
			return Boolean( state.message );
		},
		successScreen: false,
		successEventUrl: '',
		get showSuccessScreen() {
			return Boolean( state.successScreen );
		},
		get hasSuccessEventUrl() {
			return Boolean( state.successEventUrl );
		},
	},
	actions: {
		onModeChange( event ) {
			state.mode = event?.target?.value || 'in_person';
			const ctx = getContext();
			const root = ctx._clanbiteFormRoot || state.root;
			syncModeUi( root, state.mode );
		},

		/**
		 * Player events: "Only me" has no guests, so the invite list is hidden for it.
		 *
		 * @param {Event} event Change event from the visibility select.
		 */
		onVisibilityChange( event ) {
			const ctx = getContext();
			const root = ctx._clanbiteFormRoot || state.root;
			const invites = root?.querySelector(
				'.clanbite-event-create-form__invites'
			);
			if ( invites ) {
				invites.hidden = event?.target?.value === 'only_me';
			}
		},

		/**
		 * Player events: narrow the friends list as the player types.
		 *
		 * @param {Event} event Input event from the search field.
		 */
		filterInvites( event ) {
			const ctx = getContext();
			const root = ctx._clanbiteFormRoot || state.root;
			const needle = String( event?.target?.value || '' )
				.trim()
				.toLowerCase();
			root?.querySelectorAll(
				'.clanbite-event-create-form__invite'
			).forEach( ( row ) => {
				row.hidden =
					needle !== '' &&
					! String( row.dataset.name || '' ).includes( needle );
			} );
		},

		onSubmit( event ) {
			if ( state.step < state.maxStep() ) {
				event.preventDefault();
				event.stopPropagation();
				actions.nextStep( event );
				return;
			}
			event.preventDefault();
			event.stopPropagation();
			void actions.submitEvent();
		},

		nextStep( event ) {
			event?.preventDefault?.();
			if ( state.step >= state.maxStep() ) {
				return;
			}

			const ctx = getContext();
			const root = ctx._clanbiteFormRoot || state.root;
			const stepScope = root?.querySelector(
				`[data-event-step="${ state.step }"]`
			);
			if ( stepScope ) {
				const requiredFields =
					stepScope.querySelectorAll( '[required]' );
				let valid = true;
				requiredFields.forEach( ( field ) => {
					if ( ! field.checkValidity() ) {
						field.reportValidity();
						valid = false;
					}
				} );
				if ( ! valid ) {
					return;
				}
			}

			state.step += 1;
			syncWizardUi( root, state.step, state.maxStep() );
		},

		previousStep( event ) {
			event?.preventDefault?.();
			if ( state.step <= 1 ) {
				return;
			}
			state.step -= 1;
			const ctx = getContext();
			const root = ctx._clanbiteFormRoot || state.root;
			syncWizardUi( root, state.step, state.maxStep() );
		},

		goToStepTab( event ) {
			event.preventDefault();
			const btn = event?.currentTarget;
			const n = Number( btn?.getAttribute( 'data-event-tab' ) );
			if ( ! n || n >= state.step ) {
				return;
			}
			state.step = n;
			const ctx = getContext();
			const root = ctx._clanbiteFormRoot || state.root;
			syncWizardUi( root, state.step, state.maxStep() );
		},

		resetAfterSuccess() {
			const ctx = getContext();
			const root = ctx._clanbiteFormRoot || state.root;
			if ( ! root ) {
				return;
			}
			state.successScreen = false;
			state.successEventUrl = '';
			state.step = 1;
			const form = root.querySelector(
				'.clanbite-event-create-form__form'
			);
			if ( form && typeof form.reset === 'function' ) {
				form.reset();
			}
			const modeSelect = root.querySelector(
				'.clanbite-event-create-form__input-mode'
			);
			state.mode = modeSelect?.value || 'in_person';
			syncModeUi( root, state.mode );
			syncWizardUi( root, state.step, state.maxStep() );
		},

		async submitEvent() {
			if ( state.isSubmitting ) {
				return;
			}
			const context = getContext();
			const root = context._clanbiteFormRoot || state.root;
			if ( ! root || ! context?.restUrl || ! context?.nonce ) {
				return;
			}

			const eventId = Number( context.eventId ) || 0;
			const isEdit = eventId > 0;

			const title =
				root
					.querySelector( '.clanbite-event-create-form__input-title' )
					?.value?.trim() || '';
			const content =
				root.querySelector(
					'.clanbite-event-create-form__input-content'
				)?.value || '';
			const mode =
				root.querySelector( '.clanbite-event-create-form__input-mode' )
					?.value || 'in_person';

			if ( ! title ) {
				state.message =
					context?.i18n?.titleRequired || 'Title required';
				state.messageType = 'error';
				return;
			}

			const payloadBody = {
				title,
				content,
				status: 'publish',
				mode,
				virtual_url:
					root.querySelector(
						'.clanbite-event-create-form__input-vurl'
					)?.value || '',
				address_line1:
					root.querySelector(
						'.clanbite-event-create-form__input-line1'
					)?.value || '',
				address_line2:
					root.querySelector(
						'.clanbite-event-create-form__input-line2'
					)?.value || '',
				locality:
					root.querySelector(
						'.clanbite-event-create-form__input-locality'
					)?.value || '',
				region:
					root.querySelector(
						'.clanbite-event-create-form__input-region'
					)?.value || '',
				postcode:
					root.querySelector(
						'.clanbite-event-create-form__input-postcode'
					)?.value || '',
				country:
					root.querySelector(
						'.clanbite-event-create-form__input-country'
					)?.value || '',
				starts_at: toMysqlUtc(
					root.querySelector(
						'.clanbite-event-create-form__input-starts'
					)?.value
				),
				ends_at: toMysqlUtc(
					root.querySelector(
						'.clanbite-event-create-form__input-ends'
					)?.value
				),
				visibility:
					root.querySelector(
						'.clanbite-event-create-form__input-vis'
					)?.value || 'public',
				attendees_visibility:
					root.querySelector(
						'.clanbite-event-create-form__input-attvis'
					)?.value || 'hidden',
			};

			const memberOutreach =
				root.querySelector(
					'.clanbite-event-create-form__input-member-outreach'
				)?.value || 'none';

			if ( context.scope === 'player' ) {
				// Friends ticked in the invite list (the list is hidden, and sends nobody, for "Only me").
				payloadBody.invite_user_ids =
					payloadBody.visibility === 'only_me'
						? []
						: Array.from(
								root.querySelectorAll(
									'.clanbite-event-create-form__invite-checkbox:checked'
								)
							).map( ( box ) => Number( box.value ) );
			}

			let payload;
			if ( isEdit ) {
				payload = { ...payloadBody };
				if ( memberOutreach !== 'none' ) {
					payload.member_outreach = memberOutreach;
				}
			} else {
				payload = {
					...payloadBody,
					scope: context.scope,
					team_id: context.teamId,
					group_id: context.groupId,
					member_outreach: memberOutreach,
				};
			}

			state.isSubmitting = true;
			state.message = '';
			state.messageType = 'info';

			try {
				const response = await restFetch(
					restUrlWithNonceQuery( context.restUrl, context.nonce ),
					{
						method: isEdit ? 'PUT' : 'POST',
						credentials: 'same-origin',
						headers: {
							'Content-Type': 'application/json',
							'X-WP-Nonce': context.nonce,
						},
						body: JSON.stringify( payload ),
					}
				);
				const body = await response.json().catch( () => ( {} ) );

				if ( response.ok && body?.id ) {
					/**
					 * Fires after an event was created or changed, before the page moves on.
					 *
					 * @param {Object}  event  The event as the server returned it.
					 * @param {boolean} isEdit True when an existing event was changed.
					 */
					window.wp?.hooks?.doAction?.(
						'clanbite.events.eventSaved',
						body,
						!! isEdit
					);
					if ( isEdit ) {
						const permalink =
							typeof body.permalink === 'string'
								? body.permalink.trim()
								: '';
						if ( permalink ) {
							window.location.assign( permalink );
						} else {
							window.location.reload();
						}
						if ( window.wp?.a11y?.speak ) {
							window.wp.a11y.speak(
								context?.i18n?.success || 'Event updated.',
								'polite'
							);
						}
						return;
					}
					const permalink =
						typeof body.permalink === 'string'
							? body.permalink.trim()
							: '';
					if ( permalink ) {
						window.location.assign( permalink );
						return;
					}
					state.message = '';
					state.messageType = 'info';
					state.successScreen = true;
					state.successEventUrl = '';
					const successEl = root.querySelector(
						'.clanbite-event-create-form__success'
					);
					if ( successEl && typeof successEl.focus === 'function' ) {
						successEl.focus();
					}
					if ( window.wp?.a11y?.speak ) {
						window.wp.a11y.speak(
							context?.i18n?.success || 'Event created.',
							'polite'
						);
					}
					return;
				}

				state.message =
					body?.message ||
					context?.i18n?.error ||
					( isEdit
						? 'Could not update event.'
						: 'Could not create event.' );
				state.messageType = 'error';
			} catch {
				state.message =
					context?.i18n?.error ||
					( isEdit
						? 'Could not update event.'
						: 'Could not create event.' );
				state.messageType = 'error';
			} finally {
				state.isSubmitting = false;
			}
		},
	},
} );
