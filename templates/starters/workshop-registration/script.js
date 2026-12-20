// Countdown to the event, from data-start and data-end of [data-lp-countdown]: the time left before the start,
// then "started" and "ended". Once the event has started, the registration ([data-lp-registration]) is hidden.
// Without JavaScript, or with a date that cannot be read, the countdown stays hidden and the date in the text
// remains the reference.
document.querySelectorAll( '.lp [data-lp-countdown]' ).forEach( function ( countdown ) {
	const start = Date.parse( countdown.dataset.start );
	const end = Date.parse( countdown.dataset.end );
	const hasEnd = ! Number.isNaN( end ) && end > start;
	let timer = null;

	if ( Number.isNaN( start ) ) {
		return;
	}

	function plural( count, word ) {
		return count + ' ' + word + ( 1 === count ? '' : 's' );
	}

	function timeLeft( milliseconds ) {
		const minutes = Math.ceil( milliseconds / 60000 );
		const days = Math.floor( minutes / 1440 );
		const hours = Math.floor( ( minutes % 1440 ) / 60 );
		const parts = [];

		if ( days ) {
			parts.push( plural( days, 'day' ) );
		}
		if ( days || hours ) {
			parts.push( plural( hours, 'hour' ) );
		}
		parts.push( plural( minutes % 60, 'minute' ) );

		return parts.join( ', ' );
	}

	// Updates the text and returns whether it can still change: false once the event has ended, or has
	// started when there is no end date.
	function update() {
		const now = Date.now();

		if ( now < start ) {
			countdown.textContent = 'Starts in ' + timeLeft( start - now ) + '.';
			return true;
		}

		document.querySelectorAll( '.lp [data-lp-registration]' ).forEach( function ( element ) {
			element.hidden = true;
		} );

		if ( hasEnd && now >= end ) {
			countdown.textContent = 'The event has ended. Thank you to everyone who took part.';
			return false;
		}

		countdown.textContent = 'The event has started.';
		return hasEnd;
	}

	countdown.hidden = false;

	if ( update() ) {
		timer = window.setInterval( function () {
			if ( ! update() ) {
				window.clearInterval( timer );
			}
		}, 30000 );
	}
} );
