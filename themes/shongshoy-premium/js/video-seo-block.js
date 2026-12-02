(function (wp) {
    if (!wp || !wp.hooks || !wp.compose || !wp.blocks || !wp.element || !wp.components || !wp.blockEditor) {
        return;
    }

    const { addFilter } = wp.hooks;
    const { createHigherOrderComponent } = wp.compose;
    const { Fragment, createElement: el } = wp.element;
    const { InspectorControls } = wp.blockEditor;
    const {
        PanelBody,
        TextControl,
        TextareaControl,
        Notice
    } = wp.components;

    const ATTRIBUTES = {
        videoSEOTitle: { type: 'string', default: '' },
        videoSEODesc: { type: 'string', default: '' },
        videoSEOThumb: { type: 'string', default: '' },
        videoSEODate: { type: 'string', default: '' },
        videoSEOUrl: { type: 'string', default: '' },
        videoSEOEmbedUrl: { type: 'string', default: '' },
        videoSEODuration: { type: 'string', default: '' },
        videoSEOExpires: { type: 'string', default: '' },
        videoSEOTranscript: { type: 'string', default: '' }
    };

    addFilter('blocks.registerBlockType', 'ss/video-seo-attributes', function (settings, name) {
        if (name !== 'core/video') {
            return settings;
        }

        settings.attributes = Object.assign({}, settings.attributes || {}, ATTRIBUTES);
        return settings;
    });

    const withVideoSEOControls = createHigherOrderComponent(function (BlockEdit) {
        return function (props) {
            if (props.name !== 'core/video') {
                return el(BlockEdit, props);
            }

            const attrs = props.attributes || {};
            const set = function (key) {
                return function (value) {
                    const next = {};
                    next[key] = value;
                    props.setAttributes(next);
                };
            };

            return el(
                Fragment,
                null,
                el(BlockEdit, props),
                el(
                    InspectorControls,
                    null,
                    el(
                        PanelBody,
                        { title: 'Video SEO', initialOpen: false },
                        el(Notice, { status: 'info', isDismissible: false }, 'Fields may stay blank. The theme will use automatic fallbacks from the video block, attachment, post title, excerpt, and featured image.'),
                        el(TextControl, {
                            label: 'Video SEO Title',
                            value: attrs.videoSEOTitle || '',
                            onChange: set('videoSEOTitle'),
                            help: 'Blank = caption, attachment title, or post title.'
                        }),
                        el(TextareaControl, {
                            label: 'Video SEO Description',
                            value: attrs.videoSEODesc || '',
                            onChange: set('videoSEODesc'),
                            help: 'Blank = caption, Rank Math description, excerpt, or content excerpt.'
                        }),
                        el(TextControl, {
                            label: 'Thumbnail URL',
                            value: attrs.videoSEOThumb || '',
                            onChange: set('videoSEOThumb'),
                            help: 'Blank = video poster, attachment thumbnail, or featured image.'
                        }),
                        el(TextControl, {
                            label: 'Upload Date',
                            value: attrs.videoSEODate || '',
                            onChange: set('videoSEODate'),
                            placeholder: '2026-07-01 or 2026-07-01T12:00:00+02:00',
                            help: 'Blank = video attachment date or post publish date.'
                        }),
                        el(TextControl, {
                            label: 'Content URL',
                            value: attrs.videoSEOUrl || '',
                            onChange: set('videoSEOUrl'),
                            help: 'Blank = video file URL from the block.'
                        }),
                        el(TextControl, {
                            label: 'Embed URL',
                            value: attrs.videoSEOEmbedUrl || '',
                            onChange: set('videoSEOEmbedUrl'),
                            help: 'Optional. Use only if the video is embedded from another player.'
                        }),
                        el(TextControl, {
                            label: 'Duration',
                            value: attrs.videoSEODuration || '',
                            onChange: set('videoSEODuration'),
                            placeholder: 'PT3M20S or 03:20',
                            help: 'Optional. Blank = attachment metadata if available.'
                        }),
                        el(TextControl, {
                            label: 'Expires',
                            value: attrs.videoSEOExpires || '',
                            onChange: set('videoSEOExpires'),
                            placeholder: 'Optional date for expiring/live videos'
                        }),
                        el(TextareaControl, {
                            label: 'Transcript',
                            value: attrs.videoSEOTranscript || '',
                            onChange: set('videoSEOTranscript'),
                            help: 'Optional. Add only if you have a concise transcript.'
                        })
                    )
                )
            );
        };
    }, 'withVideoSEOControls');

    addFilter('editor.BlockEdit', 'ss/video-seo-controls', withVideoSEOControls);
})(window.wp);
