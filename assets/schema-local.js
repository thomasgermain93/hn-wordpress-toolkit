/* Réglages > HN Toolkit > Schéma entreprise locale : sélecteur de logo (médiathèque). */
jQuery(function ($) {
    var frame;
    var $box = $('.hn-schema-logo');

    $box.on('click', '.hn-schema-logo-pick', function (e) {
        e.preventDefault();
        if (!frame) {
            frame = wp.media({
                title: 'Logo de l\'entreprise',
                button: { text: 'Utiliser ce logo' },
                library: { type: 'image' },
                multiple: false
            });
            frame.on('select', function () {
                var img = frame.state().get('selection').first().toJSON();
                var url = img.sizes && img.sizes.thumbnail ? img.sizes.thumbnail.url : img.url;
                $box.find('.hn-schema-logo-id').val(img.id);
                $box.find('.hn-schema-logo-preview').attr('src', url).show();
                $box.find('.hn-schema-logo-remove').prop('hidden', false);
            });
        }
        frame.open();
    });

    $box.on('click', '.hn-schema-logo-remove', function (e) {
        e.preventDefault();
        $box.find('.hn-schema-logo-id').val('0');
        $box.find('.hn-schema-logo-preview').attr('src', '').hide();
        $(this).prop('hidden', true);
    });
});
