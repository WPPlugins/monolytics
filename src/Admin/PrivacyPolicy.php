<?php

namespace MonolyticsWordPress\Admin;

final class PrivacyPolicy
{
    const SERVICE_URL = 'https://monolytics.app/';
    const PRIVACY_POLICY_URL = 'https://monolytics.app/privacy_policy';
    const TERMS_OF_USE_URL = 'https://monolytics.app/terms_of_use';

    public static function getSuggestedContent(
        $service_url = self::SERVICE_URL,
        $privacy_policy_url = self::PRIVACY_POLICY_URL,
        $terms_of_use_url = self::TERMS_OF_USE_URL
    ) {
        $service_link = sprintf(
            '<a href="%1$s" target="_blank" rel="noopener noreferrer">%1$s</a>',
            esc_url($service_url)
        );
        $privacy_policy_link = sprintf(
            '<a href="%1$s" target="_blank" rel="noopener noreferrer">%1$s</a>',
            esc_url($privacy_policy_url)
        );
        $terms_of_use_link = sprintf(
            '<a href="%1$s" target="_blank" rel="noopener noreferrer">%1$s</a>',
            esc_url($terms_of_use_url)
        );

        return implode(
            "\n\n",
            array(
                '<p class="privacy-policy-tutorial">This text can be copied into your site privacy policy if you use the Monolytics WordPress plugin.</p>',
                '<strong class="privacy-policy-tutorial">Suggested Text:</strong>',
                'Monolytics does not contact external services until a site administrator explicitly starts the Monolytics connect flow from the WordPress admin area.',
                'When a site administrator connects this site to Monolytics, the plugin sends the site URL, the site name, installation identifiers required for the connection, and analytics settings such as the DataLayer interception state to Monolytics-hosted services so the correct site can be created or reused and kept in sync.',
                'If the connected site keeps local tracking enabled, the plugin also loads the Monolytics tracker script from `cloud.monolytics.app` on the public front end so Monolytics can attribute tracked sessions and events to the connected domain. The tracker is not injected into wp-admin.',
                sprintf(
                    'You can learn more about the service at %1$s, review the Monolytics privacy policy at %2$s, and review the Monolytics terms of use at %3$s.',
                    $service_link,
                    $privacy_policy_link,
                    $terms_of_use_link
                ),
            )
        );
    }
}
