( function( window, $ ) {
	'use strict';

	var config = window.crCaptchaConfig || {};

	var API_OBJECTS = {
		turnstile: 'turnstile',
		hcaptcha: 'hcaptcha',
		recaptcha2: 'grecaptcha',
		recaptcha3: 'grecaptcha'
	};

	var READY_INTERVAL = 100;
	var READY_ATTEMPTS = 150;
	var invisibleWidgets = Object.create( null );

	function widgetType( container ) {
		if ( ! container ) {
			return config.type || "";
		}
		var widget = widgetIn( container );
		return widget.length ? widget.attr( "data-crcaptcha-type" ) : "";
	}

	function isInvisible( container ) {
		return "recaptcha3" === widgetType( container );
	}

	function api( type ) {
		var name = API_OBJECTS[type];
		return ( name && window[name] ) ? window[name] : null;
	}

	function onApiReady( type, callback ) {
		var attempts = 0;
		( function check() {
			var provider = api( type );
			if ( provider && 'function' === typeof provider.render ) {
				callback( provider );
				return;
			}
			attempts++;
			if ( attempts > READY_ATTEMPTS ) {
				callback( null );
				return;
			}
			window.setTimeout( check, READY_INTERVAL );
		} )();
	}

	function widgetIn( container ) {
		if ( ! container ) {
			container = $( document );
		}
		var widget = $( container ).find( ".cr-captcha" );
		if ( ! widget.length && $( container ).hasClass( "cr-captcha" ) ) {
			widget = $( container );
		}
		return widget.first();
	}

	function render( container ) {
		var widgets = container ? $( container ).find( ".cr-captcha-widget" ) : $( ".cr-captcha-widget" );
		if ( container && $( container ).hasClass( "cr-captcha-widget" ) ) {
			widgets = widgets.add( container );
		}
		widgets.each( function() {
			var widget = $( this );
			var type = widget.attr( "data-crcaptcha-type" );
			if ( "qna" === widget.attr( "data-crcaptcha-context" ) && ! widget.is( ":visible" ) ) {
				return;
			}
			if ( widget.attr( "data-crcaptcha-rendered" ) ) {
				return;
			}
			widget.attr( "data-crcaptcha-rendered", "1" );
			onApiReady( type, function( provider ) {
				if ( ! provider ) {
					widget.removeAttr( "data-crcaptcha-rendered" );
					return;
				}
				var params = {
					sitekey: widget.attr( "data-sitekey" )
				};

				if ( "turnstile" === type ) {
					params.theme = config.theme || "light";
					if ( config.language ) {
						params.language = config.language;
					}
				}

				try {
					widget.data( "crCaptchaWidgetId", provider.render( widget[0], params ) );
				} catch ( e ) {
					widget.removeAttr( "data-crcaptcha-rendered" );
				}
			} );
		} );
	}

	function getResponse( container ) {
		var widget = widgetIn( container );
		if ( ! widget.length ) {
			return "";
		}
		if ( isInvisible( container ) ) {
			return widget.find( ".cr-captcha-response" ).val() || "";
		}
		var provider = api( widgetType( container ) );
		if ( ! provider || 'function' !== typeof provider.getResponse ) {
			return "";
		}
		var widgetId = widget.data( "crCaptchaWidgetId" );
		if ( undefined === widgetId ) {
			return "";
		}
		try {
			return provider.getResponse( widgetId ) || "";
		} catch ( e ) {
			return "";
		}
	}

	function reset( container ) {
		var widget = widgetIn( container );
		if ( ! widget.length ) {
			return;
		}
		if ( isInvisible( container ) ) {
			widget.find( ".cr-captcha-response" ).val( "" );
			return;
		}
		var provider = api( widgetType( container ) );
		if ( ! provider || 'function' !== typeof provider.reset ) {
			return;
		}
		var widgetId = widget.data( "crCaptchaWidgetId" );
		if ( undefined === widgetId ) {
			return;
		}
		try {
			provider.reset( widgetId );
		} catch ( e ) {}
	}

	function execute( container, callback ) {
		var type = widgetType( container );
		if ( ! type ) {
			callback( "" );
			return;
		}
		if ( ! isInvisible( container ) ) {
			callback( getResponse( container ) );
			return;
		}
		var widget = widgetIn( container );
		var siteKey = widget.attr( "data-sitekey" );
		if ( ! siteKey ) {
			callback( "" );
			return;
		}
		var completed = false;
		var timeout = window.setTimeout( function() {
			finish( "" );
		}, ( READY_ATTEMPTS + 50 ) * READY_INTERVAL );
		function finish( token ) {
			if ( completed ) {
				return;
			}
			completed = true;
			window.clearTimeout( timeout );
			callback( token );
		}
		onApiReady( type, function( provider ) {
			if ( ! provider || completed ) {
				finish( "" );
				return;
			}
			var run = function() {
				if ( completed ) {
					return;
				}
				try {
					if ( undefined === invisibleWidgets[siteKey] ) {
						var element = document.createElement( "div" );
						document.body.appendChild( element );
						invisibleWidgets[siteKey] = provider.render( element, { sitekey: siteKey, size: "invisible" } );
					}
					provider.execute( invisibleWidgets[siteKey], { action: "submit" } ).then( function( token ) {
						if ( completed ) {
							return;
						}
						widget.find( ".cr-captcha-response" ).val( token );
						finish( token || "" );
					}, function() {
						finish( "" );
					} );
				} catch ( e ) {
					finish( "" );
				}
			};
			try {
				if ( 'function' === typeof provider.ready ) {
					provider.ready( run );
				} else {
					run();
				}
			} catch ( e ) {
				finish( "" );
			}
		} );
	}

	function consume( container, callback ) {
		execute( container, function( token ) {
			reset( container );
			callback( token );
		} );
	}

	window.crCaptcha = {
		type: function() {
			return config.type || "";
		},
		isEnabled: function() {
			return !! config.type;
		},
		isInvisible: isInvisible,
		responseField: function() {
			return config.responseField || "";
		},
		errorText: function() {
			return config.errorText || "";
		},
		render: render,
		getResponse: getResponse,
		reset: reset,
		execute: execute,
		consume: consume
	};

	$( document ).ready( function() {
		render();
		$( document ).on( "ajaxComplete", function() {
			render();
		} );
	} );

} )( window, jQuery );
