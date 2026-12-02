(function ($) {
	'use strict';

	var config = window.ShongshoyPolylangSiteIdentity || {};

	$(document).on('click', '[data-ss-pll-media-choose]', function () {
		var field = $(this).closest('[data-ss-pll-media-field]');
		var frame = wp.media({
			title: config.choose || 'Choose image',
			button: { text: config.use || 'Use this image' },
			library: { type: 'image' },
			multiple: false
		});

		frame.on('select', function () {
			var attachment = frame.state().get('selection').first().toJSON();
			var preview = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url;
			field.find('[data-ss-pll-media-id]').val(attachment.id);
			field.find('[data-ss-pll-media-preview]').html($('<img>', { src: preview, alt: '' }));
			field.find('[data-ss-pll-media-remove]').prop('hidden', false);
		});

		frame.open();
	});

	$(document).on('click', '[data-ss-pll-media-remove]', function () {
		var field = $(this).closest('[data-ss-pll-media-field]');
		field.find('[data-ss-pll-media-id]').val('0');
		field.find('[data-ss-pll-media-preview]').html($('<span>').text(field.attr('data-ss-pll-media-empty') || config.themeDefault || 'Theme default'));
		$(this).prop('hidden', true);
	});
}(jQuery));
