<?php
namespace Nebulas\EditorialMCP;
defined( 'ABSPATH' ) || exit;

function setup_url() {
    return admin_url( 'edit.php?page=nebulas-editorial-mcp-inbox' );
}

function permissions_for( $uid ) {
    global $wpdb;
    $value = get_user_meta( $uid, $wpdb->get_blog_prefix() . 'nem_permissions', true );
    // Respect existing manual integrations until the author changes preferences.
    return is_array( $value ) ? $value : array( 'draft', 'schedule', 'update' );
}

function permits( $uid, $args ) {
    $right = ! empty( $args['post_id'] ) ? 'update' : ( ! empty( $args['publish_at'] ) ? 'schedule' : 'draft' );
    return in_array( $right, permissions_for( $uid ), true );
}

function revoke_all( $uid ) {
    foreach ( clients() as $client => $url ) {
        disconnect( $uid, $client );
    }
    delete_user_meta( $uid, grant_key() );
}

function configure( $data ) {
    global $wpdb;
    $uid = get_current_user_id();
    $nonce = $data['nem_nonce'] ?? '';
    if ( ! current_user_can( 'edit_posts' ) || ! current_user_can( 'edit_user', $uid )
        || ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'nem_setup_' . get_current_blog_id() ) ) {
        return false;
    }
    $op = $data['nem_setup'] ?? '';
    if ( is_string( $op ) && isset( clients()[ $op ] ) ) {
        disconnect( $uid, $op );
        return true;
    }
    if ( 'save' !== $op ) {
        return false;
    }
    if ( current_user_can( 'manage_options' ) ) {
        update_option( 'nem_review_enabled', isset( $data['site'] ) ? '1' : '0' );
        if ( ! oauth_config() ) {
            update_option( 'nem_native', isset( $data['native'] ) ? '1' : '0' );
        }
    }
    $prefix = $wpdb->get_blog_prefix();
    if ( ! isset( $data['author'] ) ) {
        delete_user_meta( $uid, $prefix . 'nem_review_opt_in' );
        revoke_all( $uid );
        return true;
    }
    if ( ! enabled() ) {
        return current_user_can( 'manage_options' );
    }
    $rights = array_values( array_intersect( array( 'draft', 'schedule', 'update' ),
        array_filter( (array) ( $data['rights'] ?? array() ), 'is_string' ) ) );
    update_user_meta( $uid, $prefix . 'nem_permissions', $rights );
    update_user_meta( $uid, $prefix . 'nem_review_opt_in', '1' );
    return true;
}

function diagnostic() {
    $cache = 'nem_discovery_' . md5( issuer() );
    $result = get_transient( $cache );
    if ( false === $result ) {
        $endpoint = preg_replace( '~^(https://[^/]+)(.*)$~', '$1/.well-known/oauth-authorization-server$2', issuer() );
        $response = wp_safe_remote_get( $endpoint, array( 'redirection' => 0, 'timeout' => 3, 'limit_response_size' => 16384 ) );
        $meta = json_decode( wp_remote_retrieve_body( $response ), true );
        $result = 200 === wp_remote_retrieve_response_code( $response )
            && issuer() === ( $meta['issuer'] ?? null ) && metadata()['token_endpoint'] === ( $meta['token_endpoint'] ?? null )
            ? 'ok' : 'unknown';
        set_transient( $cache, $result, 60 );
    }
    return $result;
}

function manual_connection_guide() {
    ?>
    <details style="max-width:980px;background:white;padding:16px;overflow-wrap:anywhere">
        <summary style="cursor:pointer;color:#135e96"><strong><?php esc_html_e( 'Manual connection instructions', 'nebulas-editorial-mcp' ); ?></strong></summary>
        <p><?php esc_html_e( 'Under Posts > Nebulas Editorial MCP, enable site reviews, WordPress sign-in and your account. Save only the permissions you need. The buttons open settings. Create the connector there using the name Nebulas Editorial MCP and this HTTPS address.', 'nebulas-editorial-mcp' ); ?></p>
        <code dir="ltr"><?php echo esc_html( resource_url() ); ?></code>
        <ul class="ul-disc">
            <li><?php esc_html_e( 'ChatGPT — Open Settings > Plugins > + > Add custom MCP server. Paste the address, select OAuth with automatic registration and choose Create as a plugin. If unavailable, check your workspace permissions.', 'nebulas-editorial-mcp' ); ?></li>
            <li><?php esc_html_e( 'Claude — In Settings > Connectors, choose Add custom connector. Enter the name and address, leave OAuth credentials blank for automatic registration and select Connect.', 'nebulas-editorial-mcp' ); ?></li>
            <li><?php esc_html_e( 'Grok — Open Connectors > New Connector > Custom. Paste the address and select OAuth with automatic registration. If required, use client ID grok, PKCE (none), no secret and scope editorial.review.', 'nebulas-editorial-mcp' ); ?></li>
        </ul>
        <p><?php esc_html_e( 'Sign in as the WordPress author, review access and approve. Test with list_categories. If it fails, check that the assistant can reach the HTTPS endpoint and OAuth discovery URLs.', 'nebulas-editorial-mcp' ); ?></p>
        <p><?php esc_html_e( 'Only for clients supporting custom headers, generate a token in advanced settings and set Authorization: Bearer <token> in the client. Never paste a token into chat or a URL.', 'nebulas-editorial-mcp' ); ?></p>
    </details>
    <?php
}

function setup_panel() {
    manual_connection_guide();
    $uid = get_current_user_id();
    $admin = current_user_can( 'manage_options' );
    $active = available( $uid );
    $rights = opted_in() ? permissions_for( $uid ) : array( 'draft', 'schedule' );
    $native = native_enabled();
    $connections = array(
        'chatgpt' => 'https://chatgpt.com/settings/plugins-settings',
        'claude' => 'https://claude.ai/settings/connectors',
        'grok' => 'https://grok.com/connectors',
    );
    $labels = array(
        'draft' => __( 'Propose drafts', 'nebulas-editorial-mcp' ),
        'schedule' => __( 'Propose schedules', 'nebulas-editorial-mcp' ),
        'update' => __( 'Propose replacements for existing content', 'nebulas-editorial-mcp' ),
    );
    ?>
    <style>
    .nem{max-width:980px;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:16px;margin:18px 0}
    .nem section{background:white;border:1px solid #c3c4c7;border-radius:8px;padding:20px;min-width:0}
    .nem h2{margin-top:0}.nem label,.nem summary{display:block;padding:7px 0}.nem summary{cursor:pointer;color:#135e96}
    .nem input[readonly]{width:100%;margin:8px 0}.nem summary:before{content:"+ "}.nem details[open] summary:before{content:"− "}
    .nem .nem-app{padding:10px 0;border-top:1px solid #ddd}.nem .nem-app form{display:inline}
    </style>
    <div class="nem">
      <section>
        <h2>1. <?php esc_html_e( 'Set up access', 'nebulas-editorial-mcp' ); ?></h2>
        <form method="post" action="<?php echo esc_url( setup_url() ); ?>">
        <?php wp_nonce_field( 'nem_setup_' . get_current_blog_id(), 'nem_nonce', false ); ?>
        <?php if ( $admin ) : ?>
          <label><input type="checkbox" name="site" <?php checked( enabled() || false === get_option( 'nem_review_enabled' ) ); ?>> <?php esc_html_e( 'Enable reviews on this site', 'nebulas-editorial-mcp' ); ?></label>
          <?php if ( ! oauth_config() ) : ?>
          <label><input type="checkbox" name="native" <?php checked( '1' === get_option( 'nem_native', '1' ) ); ?>> <?php esc_html_e( 'Use WordPress sign-in for compatible assistants', 'nebulas-editorial-mcp' ); ?></label>
          <?php endif; ?>
        <?php elseif ( ! enabled() ) : ?>
          <p><?php esc_html_e( 'Ask an administrator to enable reviews first.', 'nebulas-editorial-mcp' ); ?></p>
        <?php endif; ?>
        <label><input type="checkbox" name="author" <?php checked( opted_in() || ! enabled() ); ?>> <?php esc_html_e( 'Enable my account', 'nebulas-editorial-mcp' ); ?></label>
        <fieldset><legend><?php esc_html_e( 'Permissions for my assistants', 'nebulas-editorial-mcp' ); ?></legend>
        <?php foreach ( $labels as $key => $label ) : ?>
          <label><input type="checkbox" name="rights[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $rights, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
        <?php endforeach; ?>
        </fieldset>
        <p><?php esc_html_e( 'All changes require your approval. Disabling your account revokes local connections.', 'nebulas-editorial-mcp' ); ?></p>
        <button class="button button-primary" name="nem_setup" value="save"><?php esc_html_e( 'Save and continue', 'nebulas-editorial-mcp' ); ?></button>
        </form>
      </section>
      <section>
        <h2>2. <?php esc_html_e( 'Connect an assistant', 'nebulas-editorial-mcp' ); ?></h2>
        <?php if ( ! is_ssl() || ! get_option( 'permalink_structure' ) ) : ?>
          <p role="alert"><?php esc_html_e( 'Check HTTPS and enable pretty permalinks for OAuth discovery.', 'nebulas-editorial-mcp' ); ?></p>
        <?php endif; ?>
        <?php if ( $active ) : ?>
          <label><?php esc_html_e( 'MCP server address', 'nebulas-editorial-mcp' ); ?>
          <input readonly value="<?php echo esc_attr( resource_url() ); ?>" onclick="this.select()"></label>
          <button type="button" class="button" onclick="const field=this.previousElementSibling.querySelector('input');field.select();navigator.clipboard.writeText(field.value).then(()=>this.textContent='✓')"><?php esc_html_e( 'Copy address', 'nebulas-editorial-mcp' ); ?></button>
          <?php if ( $native ) : ?>
          <p role="status"><?php echo 'ok' === diagnostic()
                ? esc_html__( 'OAuth discovery verified.', 'nebulas-editorial-mcp' )
                : esc_html__( 'Discovery not verified. Check server loopback, permalinks and firewall.', 'nebulas-editorial-mcp' ); ?></p>
          <p><?php esc_html_e( 'Add the address in your assistant. Choose OAuth with automatic registration, then authorize in WordPress.', 'nebulas-editorial-mcp' ); ?></p>
          <?php foreach ( array( 'chatgpt' => 'ChatGPT', 'claude' => 'Claude', 'grok' => 'Grok' ) as $client => $label ) :
              $key = connection_key( $uid, $client );
              $grant = get_option( $key );
              $seen = get_transient( $key . '_seen' );
              $connected = $grant && $grant['expiry'] > time() && $grant['epoch'] === get_option( $key . '_epoch', '' );
              ?>
            <div class="nem-app">
            <strong><?php echo esc_html( $label ); ?></strong>
            <?php if ( $connected ) : ?>
              <?php esc_html_e( 'Authorized', 'nebulas-editorial-mcp' ); ?>
              <form method="post">
              <?php wp_nonce_field( 'nem_setup_' . get_current_blog_id(), 'nem_nonce', false ); ?>
              <button class="button" name="nem_setup" value="<?php echo esc_attr( $client ); ?>"><?php esc_html_e( 'Disconnect', 'nebulas-editorial-mcp' ); ?></button>
              </form>
              <?php if ( $seen ) : ?><p><?php echo esc_html( __( 'Last activity', 'nebulas-editorial-mcp' ) . ' · ' . wp_date( 'Y-m-d H:i', $seen ) ); ?></p><?php endif; ?>
            <?php else : ?>
              <a class="button" rel="noopener noreferrer" target="_blank" href="<?php echo esc_url( $connections[ $client ] ); ?>"><?php esc_html_e( 'Open connections', 'nebulas-editorial-mcp' ); ?></a>
            <?php endif; ?>
            <?php if ( 'chatgpt' === $client && ! $connected ) : ?>
              <p><?php esc_html_e( 'This opens ChatGPT settings. Select Plugins, +, Add custom MCP server. Name it Nebulas Editorial MCP, paste the address above and choose OAuth with automatic registration (DCR).', 'nebulas-editorial-mcp' ); ?></p>
            <?php endif; ?>
            <?php if ( 'grok' === $client && ! $connected ) : ?>
              <p><?php esc_html_e( 'Choose New Connector, Custom, then OAuth. If prompted, use client ID grok, PKCE only (none), and leave the client secret empty.', 'nebulas-editorial-mcp' ); ?></p>
            <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php endif; ?>
          <p><?php esc_html_e( 'Grok and other clients can use the advanced token option if they support bearer authentication.', 'nebulas-editorial-mcp' ); ?></p>
        <?php else : ?>
          <p><?php esc_html_e( 'Save site and account access to see connection options.', 'nebulas-editorial-mcp' ); ?></p>
        <?php endif; ?>
      </section>
    </div>
    <?php
}

add_filter( 'plugin_action_links_nebulas-editorial-mcp/nebulas-editorial-mcp.php', static function ( $links ) {
    array_unshift( $links, '<a href="' . esc_url( setup_url() ) . '">' . esc_html__( 'Set up access', 'nebulas-editorial-mcp' ) . '</a>' );
    return $links;
} );
