/**
 * Codiffy Pricing Rules and Promotions - rule editor.
 *
 * Containers (rules, conditions, ranges, group products) hold "driver" selects. Parts with data-when show only
 * when one of their tokens ("method:bulk", "k:range", "tkind:category"...) is active in their container.
 * Inputs get their names only when the form is saved, and only when visible, so hidden alternatives are never posted.
 */
( function () {
	'use strict';

	var cfg = window.codiffyDpdAdmin || {};
	var BASE = 'codiffy_dpd_rules';
	var MULTI_CHECK = [ 'days_list' ];

	function container( el ) {
		return el.closest( '[data-container]' );
	}

	function own( root, selector ) {
		return Array.prototype.filter.call( root.querySelectorAll( selector ), function ( el ) {
			return container( el.parentElement ) === root;
		} );
	}

	function tokens( root ) {
		var list = [];
		own( root, '.codiffy-dpd-driver' ).forEach( function ( driver ) {
			var option = driver.options[ driver.selectedIndex ];
			list.push( driver.getAttribute( 'data-name' ) + ':' + driver.value );
			if ( option && option.getAttribute( 'data-tokens' ) ) {
				list = list.concat( option.getAttribute( 'data-tokens' ).split( ' ' ) );
			}
		} );
		return list;
	}

	function sync( root ) {
		var active = tokens( root );
		own( root, '[data-when]' ).forEach( function ( part ) {
			part.hidden = ! part.getAttribute( 'data-when' ).split( ' ' ).some( function ( t ) {
				return active.indexOf( t ) > -1;
			} );
		} );
		root.querySelectorAll( '[data-container]' ).forEach( function ( child ) {
			if ( container( child.parentElement ) === root ) {
				sync( child );
			}
		} );
	}

	function initSelects() {
		if ( window.jQuery ) {
			window.jQuery( document.body ).trigger( 'wc-enhanced-select-init' );
		}
	}

	function announce( editor, text ) {
		var live = editor.querySelector( '.codiffy-dpd-live' );
		if ( live && text ) {
			live.textContent = '';
			window.setTimeout( function () {
				live.textContent = text;
			}, 50 );
		}
	}

	function fromTemplate( editor, name ) {
		return editor.querySelector( '.codiffy-dpd-tpl-' + name ).content.firstElementChild.cloneNode( true );
	}

	function path( field ) {
		return field.split( '.' ).map( function ( part ) {
			return '[' + part + ']';
		} ).join( '' );
	}

	function summary( rule ) {
		var method = rule.querySelector( 'select[data-field="method"]' );
		var title = rule.querySelector( 'input[data-field="title"]' );
		var text = method ? method.options[ method.selectedIndex ].text : ( title ? title.value : '' );
		rule.querySelector( '.codiffy-dpd-summary' ).textContent = text;
	}

	function renumber( editor ) {
		var rules = editor.querySelectorAll( '.codiffy-dpd-rules > .codiffy-dpd-rule' );
		rules.forEach( function ( rule, i ) {
			rule.querySelector( '.codiffy-dpd-rule-num' ).textContent = ( cfg.ruleLabel || 'Rule %d' ).replace( '%d', i + 1 );
		} );
		editor.querySelector( '.codiffy-dpd-empty' ).hidden = rules.length > 0;
	}

	function nameInputs( editor ) {
		var marker = document.createElement( 'input' );
		marker.type = 'hidden';
		marker.name = BASE + '[__js]';
		marker.value = '1';
		editor.appendChild( marker );

		editor.querySelectorAll( '.codiffy-dpd-rules > .codiffy-dpd-rule' ).forEach( function ( rule, r ) {
			var prefix = BASE + '[' + r + ']';
			rule.querySelectorAll( '[data-field]' ).forEach( function ( el ) {
				var hidden = el.closest( '[hidden]' );
				var item = el.closest( '.codiffy-dpd-item' );
				var field = el.getAttribute( 'data-field' );
				var multi = ( 'SELECT' === el.tagName && el.multiple ) || MULTI_CHECK.indexOf( field ) > -1;
				var name;
				if ( hidden && rule.contains( hidden ) ) {
					el.removeAttribute( 'name' );
					return;
				}
				if ( item && rule.contains( item ) ) {
					var list = item.parentElement.getAttribute( 'data-list' );
					var index = Array.prototype.indexOf.call( item.parentElement.children, item );
					name = prefix + '[' + list + '][' + index + ']' + path( field );
				} else {
					name = prefix + path( field );
				}
				el.name = name + ( multi ? '[]' : '' );
			} );
		} );
	}

	function setup( editor ) {
		var list = editor.querySelector( '.codiffy-dpd-rules' );
		var dragged = null;

		list.querySelectorAll( '.codiffy-dpd-rule' ).forEach( sync );

		editor.addEventListener( 'change', function ( e ) {
			if ( e.target.classList.contains( 'codiffy-dpd-driver' ) ) {
				sync( container( e.target ) );
			}
			if ( 'method' === e.target.getAttribute( 'data-field' ) ) {
				summary( e.target.closest( '.codiffy-dpd-rule' ) );
			}
		} );
		editor.addEventListener( 'input', function ( e ) {
			if ( 'title' === e.target.getAttribute( 'data-field' ) ) {
				summary( e.target.closest( '.codiffy-dpd-rule' ) );
			}
		} );

		editor.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( 'button' );
			var rule;
			if ( ! button || ! editor.contains( button ) ) {
				return;
			}
			rule = button.closest( '.codiffy-dpd-rule' );

			if ( button.classList.contains( 'codiffy-dpd-add-rule' ) ) {
				rule = fromTemplate( editor, 'rule' );
				list.appendChild( rule );
				sync( rule );
				renumber( editor );
				initSelects();
				rule.querySelector( '[data-field="note"]' ).focus();
			} else if ( button.classList.contains( 'codiffy-dpd-add' ) ) {
				var item = fromTemplate( editor, button.getAttribute( 'data-add' ) );
				button.parentNode.querySelector( '.codiffy-dpd-list' ).appendChild( item );
				sync( item );
				initSelects();
				( item.querySelector( 'select, input' ) || button ).focus();
			} else if ( button.classList.contains( 'codiffy-dpd-remove-item' ) ) {
				var part = button.closest( 'fieldset' );
				button.closest( '.codiffy-dpd-item' ).remove();
				part.querySelector( '.codiffy-dpd-add' ).focus();
			} else if ( button.classList.contains( 'codiffy-dpd-remove-rule' ) ) {
				if ( window.confirm( cfg.confirmRemove || 'Remove this rule?' ) ) {
					rule.remove();
					renumber( editor );
					editor.querySelector( '.codiffy-dpd-add-rule' ).focus();
					announce( editor, cfg.removed );
				}
			} else if ( button.classList.contains( 'codiffy-dpd-up' ) && rule.previousElementSibling ) {
				list.insertBefore( rule, rule.previousElementSibling );
				renumber( editor );
				button.focus();
				announce( editor, cfg.moved );
			} else if ( button.classList.contains( 'codiffy-dpd-down' ) && rule.nextElementSibling ) {
				list.insertBefore( rule.nextElementSibling, rule );
				renumber( editor );
				button.focus();
				announce( editor, cfg.moved );
			} else if ( button.classList.contains( 'codiffy-dpd-toggle-body' ) ) {
				var open = 'true' === button.getAttribute( 'aria-expanded' );
				button.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
				rule.classList.toggle( 'is-collapsed', open );
			}
		} );

		// Drag and drop by the rule header; the arrow buttons do the same from the keyboard.
		list.addEventListener( 'mousedown', function ( e ) {
			var rule = e.target.closest( '.codiffy-dpd-rule' );
			if ( rule ) {
				rule.draggable = !! e.target.closest( '.codiffy-dpd-handle, .codiffy-dpd-rule-num, .codiffy-dpd-summary' );
			}
		} );
		list.addEventListener( 'dragstart', function ( e ) {
			if ( ! e.target.classList || ! e.target.classList.contains( 'codiffy-dpd-rule' ) ) {
				return;
			}
			dragged = e.target;
			dragged.classList.add( 'is-dragging' );
			e.dataTransfer.effectAllowed = 'move';
			e.dataTransfer.setData( 'text/plain', '' );
		} );
		list.addEventListener( 'dragover', function ( e ) {
			var over = e.target.closest( '.codiffy-dpd-rule' );
			if ( ! dragged || ! over || over === dragged ) {
				return;
			}
			e.preventDefault();
			var box = over.getBoundingClientRect();
			list.insertBefore( dragged, e.clientY > box.top + box.height / 2 ? over.nextSibling : over );
		} );
		list.addEventListener( 'dragend', function () {
			if ( dragged ) {
				dragged.classList.remove( 'is-dragging' );
				dragged = null;
				renumber( editor );
			}
		} );

		editor.closest( 'form' ).addEventListener( 'submit', function () {
			nameInputs( editor );
		} );
		renumber( editor );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '.codiffy-dpd-editor' ).forEach( setup );
	} );
}() );
