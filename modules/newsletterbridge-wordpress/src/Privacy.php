<?php

declare(strict_types=1);

namespace NewsletterBridge\WordPress;

/**
 * Suggested text for the site's privacy policy (Settings > Privacy > Policy Guide). WordPress leaves the paragraphs
 * with the class "privacy-policy-tutorial" out when the text is copied: they are for the site owner only.
 */
final class Privacy
{
    public static function register(): void
    {
        wp_add_privacy_policy_content('Yoolab Newsletter Bridge for YOOtheme Pro', wp_kses_post(self::text()));
    }

    private static function text(): string
    {
        return '<p class="privacy-policy-tutorial">' . esc_html__('This plugin hands the email address, and the name when you chose a field for it, to AcyMailing on this site. AcyMailing stores them, sends the newsletters and handles unsubscribing: describe that too, and for how long you keep the data.', 'yoolab-newsletter-bridge-for-yootheme-pro') . '</p>'
            . '<p><strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'yoolab-newsletter-bridge-for-yootheme-pro') . ' </strong>'
            . esc_html__('When you tick the newsletter box in one of our forms, we add your email address, and your name if you gave it, to our newsletter list. Without the tick nothing is added. You can unsubscribe at any time with the link in each newsletter.', 'yoolab-newsletter-bridge-for-yootheme-pro') . '</p>';
    }
}
