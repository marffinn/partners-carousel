jQuery(function ($) {
	'use strict';

	var $list = $('#pcar-list');
	var $empty = $('.pcar-empty');
	var tpl = $.trim($('#pcar-row-tpl').html() || '');
	var counter = 1000;
	var frame;

	function refreshEmpty() {
		$empty.prop('hidden', $list.children().length > 0);
	}

	/* ---- Sortable ---- */
	$list.sortable({
		handle: '.pcar-handle',
		axis: 'y',
		placeholder: 'pcar-placeholder',
		forcePlaceholderSize: true,
		tolerance: 'pointer'
	});

	/* ---- Add rows from the media library ---- */
	function addAttachment(att) {
		var thumb = att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url;
		var $row = $(tpl.replace(/__INDEX__/g, counter++));
		$row.find('.pcar-id').val(att.id);
		$row.find('.pcar-thumb img').attr('src', thumb);
		$row.find('.pcar-name').val(att.alt || att.title || '');
		if (window.pcarAdmin && pcarAdmin.defaultNewTab) {
			$row.find('.pcar-newtab').prop('checked', true);
		}
		$list.append($row);
	}

	$('#pcar-add').on('click', function (e) {
		e.preventDefault();
		if (!frame) {
			frame = wp.media({
				title: pcarAdmin.i18n.title,
				button: { text: pcarAdmin.i18n.button },
				library: { type: 'image' },
				multiple: true
			});
			frame.on('select', function () {
				frame.state().get('selection').each(function (a) {
					addAttachment(a.toJSON());
				});
				refreshEmpty();
			});
		}
		frame.open();
	});

	/* ---- Remove ---- */
	$list.on('click', '.pcar-remove', function () {
		$(this).closest('.pcar-row').fadeOut(150, function () {
			$(this).remove();
			refreshEmpty();
		});
	});

	/* ---- Tabs (all panels live in one form, so a single Save stores everything) ---- */
	function showTab(name) {
		var $tab = $('.pcar-tabs [data-tab="' + name + '"]');
		if (!$tab.length) { name = 'partners'; }
		$('.pcar-tabs .nav-tab').removeClass('nav-tab-active').filter('[data-tab="' + name + '"]').addClass('nav-tab-active');
		$('.pcar-panel').prop('hidden', true).filter('[data-panel="' + name + '"]').prop('hidden', false);
		try { sessionStorage.setItem('pcarTab', name); } catch (e) {}
	}

	$('.pcar-tabs').on('click', '.nav-tab', function (e) {
		e.preventDefault();
		showTab($(this).data('tab'));
	});

	var start = (window.location.hash || '').replace('#', '');
	if (!start) {
		try { start = sessionStorage.getItem('pcarTab') || ''; } catch (e) {}
	}
	showTab(start || 'partners');

	/* ---- Accent colour ---- */
	$('#pcar-accent').on('input change', function () {
		$('#' + $(this).data('target')).val(this.value);
	});
	$('#pcar-accent-reset').on('click', function () {
		$('#pcar-accent-val').val('');
		$('#pcar-accent').val('#2271b1');
	});

	refreshEmpty();
});
