<?php

namespace MonolyticsWordPress\Admin;

final class PrivacyPolicy
{
    const SERVICE_URL = 'https://monolytics.app/';
    const PRIVACY_POLICY_URL = 'https://monolytics.app/privacy-policy/';
    const TERMS_OF_USE_URL = 'https://monolytics.app/terms-of-use/';
    const SENTRY_PRIVACY_POLICY_URL = 'https://sentry.io/privacy/';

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
        $sentry_privacy_policy_link = sprintf(
            '<a href="%1$s" target="_blank" rel="noopener noreferrer">%1$s</a>',
            esc_url(self::SENTRY_PRIVACY_POLICY_URL)
        );
        $terms_of_use_link = sprintf(
            '<a href="%1$s" target="_blank" rel="noopener noreferrer">%1$s</a>',
            esc_url($terms_of_use_url)
        );

        // WordPress's own suggested text puts the "Suggested text:" label inline at the
        // start of the first paragraph; a label on its own leaves an empty gap in the guide.
        $suggested_text_label = '<strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'monolytics') . ' </strong>';

        $paragraphs = array(
            $suggested_text_label . esc_html__('Monolytics does not contact external services until a site administrator explicitly starts the Monolytics connect flow from the WordPress admin area.', 'monolytics'),
            esc_html__('When a site administrator connects this site to Monolytics, the plugin sends the site URL, the site name, installation identifiers required for the connection, and analytics settings such as the DataLayer interception state to Monolytics-hosted services so the correct site can be created or reused and kept in sync.', 'monolytics'),
            esc_html__('If the connected site keeps local tracking enabled, the plugin also loads the Monolytics tracker script from cloud.monolytics.app on the public front end so Monolytics can attribute tracked sessions and events to the connected domain. The tracker is not injected into wp-admin.', 'monolytics'),
            // Each visitor-data claim below follows the tracker and the product documentation
            // in monolytics/monolytics-app as of v1.427.0. The public Monolytics privacy policy
            // is being aligned with it (monolytics/monolytics-web#490 and #443).
            esc_html__('On the pages where it runs, the tracker collects the pages a visitor opens, the referring site, the visitor\'s browser, device and operating system, and the events and visitor properties this site sends to Monolytics, including dataLayer events when DataLayer event tracking is on. Monolytics also receives the visitor\'s IP address and the header information the browser sends. The tracker keeps a visit identifier in the monolytics-session-id cookie and a browser identifier in the monolytics-client-id cookie.', 'monolytics'),
            esc_html__('For visits that match an active Monolytics recording campaign, and for a limited daily sample of other visits, the tracker also records the visit so it can be replayed: the page content shown to the visitor, mouse movements, clicks, scrolling and form interactions, page errors, console errors and warnings, the requests the page sends to this site, and requests to other sites that fail, with details such as the host, the address path with the identifiers that it recognizes removed, the status, and the timing or error message. Before this data leaves the browser, the tracker masks text typed into form fields, masks card numbers, card expiry dates, card security codes, phone numbers and email addresses that it recognizes in page text, and leaves out everything inside page elements marked with the data-monolytics-private attribute. Recognition works on a best-effort basis and can miss values.', 'monolytics'),
            esc_html__('In visit recordings, text that visitors type into this site\'s form fields leaves the browser only from search fields and from fields this site marks with the data-monolytics-allow-text attribute. All other text typed into those fields is masked in the visitor\'s browser and is not sent, not even its length. Password and email fields, fields with an autocomplete value other than off, and anything inside data-monolytics-private never send typed text. Before typed text that was sent is analyzed, Monolytics masks email addresses, phone numbers, card numbers and other values it recognizes as private, on a best-effort basis.', 'monolytics'),
            esc_html__('If this site shows Monolytics surveys, the answers visitors give, including any text they write in a survey, are sent to Monolytics and stored with the visit.', 'monolytics'),
            esc_html__('Monolytics stores this data on servers and object storage hosted by Hetzner in Nuremberg, Germany. Service providers that host and run the Monolytics service, including AI model providers that power its AI assistant, process it for Monolytics, as the Monolytics privacy policy describes.', 'monolytics'),
            sprintf(
                /* translators: %1$s: link to the Sentry privacy policy. */
                esc_html__('If a site administrator turns on error reporting in the Monolytics settings (it is off by default), an error the plugin meets while connecting to Monolytics, refreshing the connection status, saving analytics settings, or disconnecting from Monolytics is sent to Sentry at o1358954.ingest.us.sentry.io, the error tracking service Monolytics uses. A report contains the error message and stack trace, the plugin version, the site URL, the site name, and the Monolytics installation identifier. Turning the setting off stops these reports. Sentry\'s privacy policy is at %1$s.', 'monolytics'),
                $sentry_privacy_policy_link
            ),
            sprintf(
                /* translators: 1: link to the Monolytics website, 2: link to the Monolytics privacy policy, 3: link to the Monolytics terms of use. */
                esc_html__('You can learn more about the service at %1$s, review the Monolytics privacy policy at %2$s, and review the Monolytics terms of use at %3$s.', 'monolytics'),
                $service_link,
                $privacy_policy_link,
                $terms_of_use_link
            ),
        );

        $content = '<p class="privacy-policy-tutorial">' . esc_html__('This text can be copied into your site privacy policy if you use the Monolytics WordPress plugin.', 'monolytics') . '</p>';
        foreach ($paragraphs as $paragraph) {
            $content .= "\n<p>" . $paragraph . '</p>';
        }

        return $content;
    }
}
