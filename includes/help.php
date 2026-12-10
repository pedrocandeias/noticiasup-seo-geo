<?php
defined( 'ABSPATH' ) || exit;

/** Contextual guidance shared by field hints and the local, translated guide. */
final class NUPSG_Help {
    public static function topics() {
        return array(
            'keyword' => array(
                'label' => __( 'Focus keyphrase', 'noticiasup-seo-geo' ),
                'hint' => __( 'Choose the main phrase that describes this article.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Use a specific phrase a reader might search for, such as “U.Porto research grants”. It guides the local SEO checks; it is not published as a meta keywords tag. If left blank, the keyphrase checks will flag missing information.', 'noticiasup-seo-geo' ),
            ),
            'keywords' => array(
                'label' => __( 'Keywords', 'noticiasup-seo-geo' ),
                'hint' => __( 'Separate the article topics with commas, for example: science, Porto, scholarships.', 'noticiasup-seo-geo' ),
                'detail' => __( 'List topics that actually appear in the article. These feed article structured data and social publishing defaults. They do not replace the focus keyphrase and are not output as search-engine meta keywords. Leave blank to omit this topic list.', 'noticiasup-seo-geo' ),
            ),
            'title' => array(
                'label' => __( 'SEO title', 'noticiasup-seo-geo' ),
                'hint' => __( 'Write a clear search title, or leave blank to use the title template.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Describe the article accurately, for example: “U.Porto opens applications for research grants”. You can use %%title%%, %%sitename%% and %%sep%%. This field changes the search metadata, not the article heading. The preview is approximate; search engines may display different text.', 'noticiasup-seo-geo' ),
            ),
            'description' => array(
                'label' => __( 'Meta description', 'noticiasup-seo-geo' ),
                'hint' => __( 'Summarise the article in a short sentence or two. Blank uses the excerpt or introduction.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Explain what the reader will find, using facts from the article. Example: “Find out who can apply for the U.Porto research grants and how to submit an application.” Avoid lists of keywords. This is a suggested search description; the displayed snippet may differ.', 'noticiasup-seo-geo' ),
            ),
            'summary' => array(
                'label' => __( 'Answer summary', 'noticiasup-seo-geo' ),
                'hint' => __( 'Write a factual summary that can be understood on its own. It will be visible above the article.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Answer the main question directly: who, what, when or where, as relevant. Example: “Applications for the research grants are open until 30 June. Students can apply through the university portal.” Confirm every fact against the article. The text appears as “Em resumo” and in article structured data; leave blank to omit it.', 'noticiasup-seo-geo' ),
            ),
            'social_title' => array(
                'label' => __( 'Social title', 'noticiasup-seo-geo' ),
                'hint' => __( 'Set a common title for social sharing. Blank uses the SEO title.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Write the title you want to reuse across networks, for example: “New research opportunities at U.Porto”. A title entered for an individual network takes priority. Save or update the article to keep your changes.', 'noticiasup-seo-geo' ),
            ),
            'social_description' => array(
                'label' => __( 'Social description', 'noticiasup-seo-geo' ),
                'hint' => __( 'Write a common sharing description. Blank uses the article meta description or excerpt.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Explain why the article is useful to the reader, without adding facts absent from the article. A description entered for an individual network takes priority. If both are blank, the plugin uses the meta description, excerpt or article introduction.', 'noticiasup-seo-geo' ),
            ),
            'social_image' => array(
                'label' => __( 'Social image URL', 'noticiasup-seo-geo' ),
                'hint' => __( 'Choose a common image for social sharing. Blank uses the featured image.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Use Choose image to select a media-library image, or paste its full public URL. Priority is: network image, shared social image, then featured image. This field does not replace the featured image of the article. Clearing it restores the fallback; it does not delete the media file.', 'noticiasup-seo-geo' ),
            ),
            'social_keywords' => array(
                'label' => __( 'Social keywords', 'noticiasup-seo-geo' ),
                'hint' => __( 'Separate common topics or hashtags with commas. Blank uses the article keywords or focus keyphrase.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Example: “U.Porto, science, #research”. These are publishing details you can copy to a network, not search-engine meta keywords. Adapt hashtags to the publication and avoid unrelated terms. Network-specific keywords take priority over this common list.', 'noticiasup-seo-geo' ),
            ),
            'network_title' => array(
                'label' => __( 'Network title', 'noticiasup-seo-geo' ),
                'hint' => __( 'Adapt the title for this network. Blank uses the shared social title, then the SEO title.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Facebook supplies the shared Open Graph preview, which other networks may also read. X has separate card metadata. For the other networks, including YouTube video titles, use Copy publishing details and enter the text when publishing; saving this field does not publish to the network.', 'noticiasup-seo-geo' ),
            ),
            'network_description' => array(
                'label' => __( 'Network description', 'noticiasup-seo-geo' ),
                'hint' => __( 'Adapt the description for this network. Blank uses the shared description, then the article defaults.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Use the tone and detail appropriate to the publication. Facebook and X affect their link preview metadata. Descriptions for other networks are saved for manual publishing. For YouTube, copy the description to the video when uploading or editing it.', 'noticiasup-seo-geo' ),
            ),
            'network_image' => array(
                'label' => __( 'Network image', 'noticiasup-seo-geo' ),
                'hint' => __( 'Choose this network’s image. Blank uses the shared social image, then the featured image.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Select a media-library image or paste a full public image URL. Facebook controls the shared Open Graph image and X its own card image. Other network images are publishing references; upload the chosen file when publishing there. Clearing the field does not delete the image.', 'noticiasup-seo-geo' ),
            ),
            'youtube_image' => array(
                'label' => __( 'YouTube thumbnail', 'noticiasup-seo-geo' ),
                'hint' => __( 'Choose the video thumbnail. Blank uses the shared social image, then the featured image.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Select the image you intend to use as the video thumbnail. This plugin stores its URL as a publishing reference; you still need to upload the file in YouTube when publishing or editing the video. Saving this field does not change an existing video.', 'noticiasup-seo-geo' ),
            ),
            'network_keywords' => array(
                'label' => __( 'Network keywords / tags', 'noticiasup-seo-geo' ),
                'hint' => __( 'Separate this network’s topics or tags with commas. Blank uses the common keywords.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Use terms relevant to the specific publication. Example: “university, research, Porto”. This list is included in Copy publishing details; it is not sent to a network automatically. For YouTube, enter the relevant terms as video tags when publishing. If common keywords are also blank, article keywords or the focus keyphrase are used.', 'noticiasup-seo-geo' ),
            ),
            'canonical' => array(
                'label' => __( 'Canonical URL', 'noticiasup-seo-geo' ),
                'hint' => __( 'Usually leave blank. Fill only to identify another preferred URL for this content.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Use a complete URL, such as https://example.org/original-article/, when this article duplicates content whose preferred version is elsewhere. Blank uses the article’s own URL. An alternative canonical excludes this article from our sitemap. It does not redirect visitors or hide the article.', 'noticiasup-seo-geo' ),
            ),
            'noindex' => array(
                'label' => __( 'Exclude from indexing', 'noticiasup-seo-geo' ),
                'hint' => __( 'Select only when this article should be excluded from search indexing and the sitemap.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Leave unchecked for articles intended to appear in search. Checking this requests noindex and removes the article from our sitemap and llms.txt. The article remains accessible through its URL; use WordPress visibility controls for private content. This does not immediately remove an existing search result.', 'noticiasup-seo-geo' ),
            ),
            'nofollow' => array(
                'label' => __( 'Link following', 'noticiasup-seo-geo' ),
                'hint' => __( 'Usually leave unchecked. Select to request nofollow for links on this article.', 'noticiasup-seo-geo' ),
                'detail' => __( 'This applies a page-level instruction asking crawlers not to follow the article’s links. It does not stop visitors from clicking links and does not exclude the article from the sitemap. If only one link needs a specific relationship, edit that link in the article instead.', 'noticiasup-seo-geo' ),
            ),
            'schema_type' => array(
                'label' => __( 'Structured data type', 'noticiasup-seo-geo' ),
                'hint' => __( 'Keep Automatic unless the content needs a different structured data type.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Automatic uses NewsArticle for posts and WebPage for pages. Select Article for a general editorial article, NewsArticle for a news story, or WebPage for a page without an article node. This describes the content to machines and does not change its visible layout. Structured data output must be enabled in Settings.', 'noticiasup-seo-geo' ),
            ),
            'network' => array(
                'label' => __( 'Network', 'noticiasup-seo-geo' ),
                'hint' => __( 'Choose the network whose publishing details you want to edit.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Each network keeps its own title, description, image and keywords. Switching networks does not save the article; use Save or Update to persist all changes. Blank fields inherit the shared values. Only Facebook and X control public link metadata; other profiles support manual publishing.', 'noticiasup-seo-geo' ),
            ),
            'publishing' => array(
                'label' => __( 'Publishing details', 'noticiasup-seo-geo' ),
                'hint' => __( 'Copy these resolved values to publish on the selected network. Edit the fields above to change them.', 'noticiasup-seo-geo' ),
                'detail' => __( 'This read-only preview includes network values and any shared or article defaults used for blank fields. Copy publishing details copies text and the image URL, not the image file. It does not post to the network or upload a YouTube video.', 'noticiasup-seo-geo' ),
            ),
            'setting_organization' => array(
                'label' => __( 'Publisher name', 'noticiasup-seo-geo' ),
                'hint' => __( 'Enter the official name of the organisation publishing the site.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Example: “Universidade do Porto”. This identifies the publisher in structured data. It is separate from individual article authors and from the WordPress site title. Use a consistent name rather than a keyword list.', 'noticiasup-seo-geo' ),
            ),
            'setting_logo' => array(
                'label' => __( 'Publisher logo URL', 'noticiasup-seo-geo' ),
                'hint' => __( 'Paste the full public URL of the publisher’s logo image.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Copy the file URL from the WordPress media library, for example https://example.org/wp-content/uploads/logo.png. Use the publisher’s logo, not an article photograph. It is used in publisher structured data and as the image for non-article social metadata. Blank omits this logo.', 'noticiasup-seo-geo' ),
            ),
            'setting_description' => array(
                'label' => __( 'Site description', 'noticiasup-seo-geo' ),
                'hint' => __( 'Briefly describe the site’s subject and audience.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Example: “News about research, teaching and university life at U.Porto”. Used as the description on non-article views and in llms.txt when enabled. Individual articles use their own descriptions. This does not change the WordPress tagline used by %%tagline%%.', 'noticiasup-seo-geo' ),
            ),
            'setting_title_template' => array(
                'label' => __( 'Title template', 'noticiasup-seo-geo' ),
                'hint' => __( 'Combine title variables, for example: %%title%% %%sep%% %%sitename%%.', 'noticiasup-seo-geo' ),
                'detail' => __( '%%title%% is the article title, %%sitename%% the WordPress site title, %%sep%% the separator below, %%tagline%% the WordPress tagline and %%excerpt%% the article excerpt. This template is used when an article’s SEO title is blank. Keep the percent signs intact. Keep %%title%% in the template to include the article title.', 'noticiasup-seo-geo' ),
            ),
            'setting_separator' => array(
                'label' => __( 'Title separator', 'noticiasup-seo-geo' ),
                'hint' => __( 'Choose the character that replaces %%sep%%, such as – or |.', 'noticiasup-seo-geo' ),
                'detail' => __( 'With the standard template, “–” produces “Article title – Site name”. The separator only appears where %%sep%% is used. Leave blank to remove the separator character from those titles.', 'noticiasup-seo-geo' ),
            ),
            'setting_schema' => array(
                'label' => __( 'Output structured data (JSON-LD)', 'noticiasup-seo-geo' ),
                'hint' => __( 'Enable to describe the publisher, site and articles in structured data.', 'noticiasup-seo-geo' ),
                'detail' => __( 'The plugin adds machine-readable JSON-LD using the saved article and publisher details. The per-article structured data type controls the article node. It does not change the visible article. When a recognised SEO plugin is active, that plugin retains ownership of structured data.', 'noticiasup-seo-geo' ),
            ),
            'setting_llms' => array(
                'label' => __( 'Publish optional llms.txt article index', 'noticiasup-seo-geo' ),
                'hint' => __( 'Enable the optional index of up to 100 public, indexable articles.', 'noticiasup-seo-geo' ),
                'detail' => __( 'When enabled, /llms.txt lists recent article links and short descriptions. It excludes private, password-protected and noindex articles, and is disabled when WordPress search visibility is off. This experimental format does not guarantee AI indexing or citations. It is separate from the XML sitemap.', 'noticiasup-seo-geo' ),
            ),
            'setting_openseo_url' => array(
                'label' => __( 'OpenSEO MCP endpoint', 'noticiasup-seo-geo' ),
                'hint' => __( 'Enter the HTTPS MCP address only if you use the optional OpenSEO research connection.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Use the MCP endpoint supplied by your hosted or self-hosted OpenSEO instance. Do not include a key in the URL. Changing this address clears the stored key. Local SEO, GEO and sitemaps work without this connection; you do not need an OpenSEO instance for those features.', 'noticiasup-seo-geo' ),
            ),
            'setting_openseo_project' => array(
                'label' => __( 'OpenSEO project ID', 'noticiasup-seo-geo' ),
                'hint' => __( 'Copy the project ID from your OpenSEO project list.', 'noticiasup-seo-geo' ),
                'detail' => __( 'After saving the connection, use Test connection / list projects in the OpenSEO tab and copy the intended project’s ID here. Use the ID, not its display name. The selected project determines the research context, including its market and language settings.', 'noticiasup-seo-geo' ),
            ),
            'setting_openseo_key' => array(
                'label' => __( 'OpenSEO API key', 'noticiasup-seo-geo' ),
                'hint' => __( 'Enter a key for the optional research connection. Blank keeps the saved key.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Use the credential issued by your OpenSEO instance. The saved value is not displayed in this form. You can instead configure NUPSG_OPENSEO_API_KEY in wp-config.php. Changing the endpoint clears the stored key. Local analysis and sitemaps need no API key.', 'noticiasup-seo-geo' ),
            ),
            'setting_clear_key' => array(
                'label' => __( 'Remove stored key', 'noticiasup-seo-geo' ),
                'hint' => __( 'Select and save settings to remove the key stored by this plugin.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Use this to disconnect the stored credential. Leaving it unchecked preserves the existing key when the key field is blank. This does not remove a key defined through NUPSG_OPENSEO_API_KEY in wp-config.php; that configuration must be edited separately.', 'noticiasup-seo-geo' ),
            ),
            'seed' => array(
                'label' => __( 'Seed keyword', 'noticiasup-seo-geo' ),
                'hint' => __( 'Enter the topic you want to research, for example: university scholarships.', 'noticiasup-seo-geo' ),
                'detail' => __( 'Use a short phrase that describes the research topic. The optional OpenSEO service uses this seed and the configured project to research related keywords. Clicking Research keyword sends this phrase, not the article body, to the configured service.', 'noticiasup-seo-geo' ),
            ),
            'paid' => array(
                'label' => __( 'Research credit acknowledgement', 'noticiasup-seo-geo' ),
                'hint' => __( 'Confirm only if you want to use your OpenSEO / DataForSEO research credits.', 'noticiasup-seo-geo' ),
                'detail' => __( 'This checkbox enables a research request that can consume credits. Checking it alone does not start a request; use Research keyword to proceed. It is unrelated to the free local SEO and GEO analysis in the article editor.', 'noticiasup-seo-geo' ),
            ),
        );
    }

    public static function topic( $field ) {
        if ( 'social_youtube_image' === $field ) { return 'youtube_image'; }
        if ( preg_match( '/^social_([a-z]+)_(title|description|image|keywords)$/D', $field, $match ) && isset( NUPSG_Social::networks()[ $match[1] ] ) ) {
            return 'network_' . $match[2];
        }
        return $field;
    }

    public static function hint( $field, $id ) {
        $topic = self::topic( $field );
        $entry = self::topics()[ $topic ] ?? null;
        if ( ! $entry ) { return ''; }
        $url = admin_url( 'admin.php?page=nupsg-help' ) . '#' . $topic;
        return '<span class="description nupsg-field-help" id="' . esc_attr( $id ) . '">' . esc_html( $entry['hint'] ) . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( sprintf( __( 'Learn more about %s (opens in a new tab)', 'noticiasup-seo-geo' ), $entry['label'] ) ) . '">' . esc_html__( 'Learn more', 'noticiasup-seo-geo' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'noticiasup-seo-geo' ) . '</span></a></span>';
    }

    public static function page() {
        if ( ! current_user_can( 'edit_posts' ) ) { return; }
        $topics = self::topics();
        echo '<div class="wrap nupsg-app nupsg-help"><h1>' . esc_html__( 'Field guide', 'noticiasup-seo-geo' ) . '</h1><p>' . esc_html__( 'Choose a field to see how to fill it in. This guide opens separately so you can keep your article or settings open.', 'noticiasup-seo-geo' ) . '</p><p class="description">' . esc_html__( 'The examples are illustrative: replace names, dates and facts with those of your article. Save or update your article after editing. When another SEO plugin is active, it may retain control of the public metadata.', 'noticiasup-seo-geo' ) . '</p><nav class="nupsg-help-index" aria-label="' . esc_attr__( 'Help topics', 'noticiasup-seo-geo' ) . '"><ul>';
        foreach ( $topics as $key => $entry ) {
            echo '<li><a href="#' . esc_attr( $key ) . '">' . esc_html( $entry['label'] ) . '</a></li>';
        }
        echo '</ul></nav>';
        foreach ( $topics as $key => $entry ) {
            echo '<section class="nupsg-card" id="' . esc_attr( $key ) . '" aria-labelledby="help-title-' . esc_attr( $key ) . '"><h2 id="help-title-' . esc_attr( $key ) . '">' . esc_html( $entry['label'] ) . '</h2><p><strong>' . esc_html( $entry['hint'] ) . '</strong></p><p>' . esc_html( $entry['detail'] ) . '</p></section>';
        }
        echo '</div>';
    }
}
