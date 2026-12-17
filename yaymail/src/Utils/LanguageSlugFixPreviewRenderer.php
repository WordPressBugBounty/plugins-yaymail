<?php

namespace YayMail\Utils;

use YayMail\Models\TemplateModel;
use YayMail\YayMailTemplate;

/**
 * Renders a stored template (by post id) with sample order data so the merchant can compare
 * candidates. Built from the post itself (not by name lookup) so it never auto-creates templates,
 * and rendered under the target language so global header/footer + translations match what
 * customers will receive after applying.
 */
class LanguageSlugFixPreviewRenderer {

    /**
     * @param int    $template_id     Template post id.
     * @param string $target_language Current translate plugin slug.
     * @return string Rendered html, '' on failure.
     */
    public static function render( $template_id, $target_language ) {
        $data = TemplateModel::find_by_id( $template_id );
        if ( empty( $data ) ) {
            return '';
        }

        $template = new YayMailTemplate();
        $template->set_id( $template_id );
        $template->set_props( $data );
        $template->set_language( $target_language );
        $template->renderer = new TemplateRenderer( $template );

        return $template->get_content(
            [
                'is_sample'             => true,
                'is_customized_preview' => true,
            ]
        );
    }
}
