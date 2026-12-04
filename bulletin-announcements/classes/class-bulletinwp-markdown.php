<?php

defined( 'ABSPATH' ) or exit;

/**
 * Server-side Markdown for bulletin messages.
 *
 * Until 3.17 each visitor's browser converted the message with markdown-it
 * and markdown-it-emoji, which made the front-end script about 170 KB larger
 * and changed the bar's height after it appeared. Rendering here produces the
 * same HTML before the page is sent: same options (inline HTML allowed, line
 * breaks kept, bare URLs linked) and the same emoji shortcodes and emoticons.
 *
 * @since 3.17.0
 */
class BULLETINWP_Markdown {
  /**
   * Rendered messages for this request, keyed by input.
   *
   * @var string[]
   */
  private static $cache = array();

  /**
   * Emoji data and the compiled pattern.
   *
   * @var array|null
   */
  private static $emoji = null;

  /**
   * Render a message: Markdown to HTML, emoji replaced, then sanitized with
   * wp_kses_post(). Safe to echo.
   *
   * @param string $text Message as saved (Markdown, may contain HTML).
   *
   * @return string
   */
  public static function render( $text ) {
    $text = (string) $text;

    if ( '' === trim( $text ) ) {
      return '';
    }

    if ( isset( self::$cache[ $text ] ) ) {
      return self::$cache[ $text ];
    }

    if ( ! class_exists( 'BULLETINWP_Parsedown' ) ) {
      require_once BULLETINWP_PLUGIN_PATH . 'core/third-party/parsedown/Parsedown.php';
    }

    // No nl2br() here: setBreaksEnabled() already turns newlines into <br />, so both would double them.
    $input = wp_kses_post( $text );

    $parsedown = new BULLETINWP_Parsedown();
    $parsedown->setBreaksEnabled( true );
    $parsedown->setUrlsLinked( true );
    $parsedown->setMarkupEscaped( false );

    // markdown-it wrote ~~text~~ as <s>; keep the same tag for existing styles.
    $html = str_replace( array( '<del>', '</del>' ), array( '<s>', '</s>' ), $parsedown->text( $input ) );
    $html = self::replace_emoji( $html );

    /**
     * Filter a bulletin message after Markdown rendering, before sanitizing.
     *
     * @since 3.17.0
     *
     * @param string $html Rendered HTML.
     * @param string $text Original message.
     */
    $html = (string) apply_filters( 'bulletinwp_rendered_message', $html, $text );

    return self::$cache[ $text ] = wp_kses_post( $html );
  }

  /**
   * Replace :shortcodes: and emoticons in text, leaving tags, <code>, <pre>
   * and auto-linked URLs alone (as markdown-it-emoji did).
   *
   * @param string $html
   *
   * @return string
   */
  private static function replace_emoji( $html ) {
    $emoji = self::emoji();

    if ( ! $emoji['pattern'] ) {
      return $html;
    }

    $parts = preg_split( '/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
    $skip  = 0;
    $out   = '';

    foreach ( $parts as $part ) {
      if ( '' === $part ) {
        continue;
      }

      if ( '<' === $part[0] ) {
        if ( preg_match( '#^<(code|pre)\b#i', $part ) ) {
          $skip++;
        } elseif ( preg_match( '#^</(code|pre)>#i', $part ) ) {
          $skip = max( 0, $skip - 1 );
        }

        $out .= $part;
        continue;
      }

      // Bare URLs that were auto-linked (link text is the URL itself).
      if ( $skip || preg_match( '#^(https?://|www\.)\S+$#i', trim( $part ) ) ) {
        $out .= $part;
        continue;
      }

      $out .= preg_replace_callback(
        $emoji['pattern'],
        function ( $match ) use ( $emoji, $part ) {
          $token = $match[0][0];
          $at    = $match[0][1];

          if ( ':' === $token[0] && ':' === substr( $token, -1 ) && strlen( $token ) > 2 ) {
            $name = substr( $token, 1, -1 );

            return isset( $emoji['defs'][ $name ] ) ? $emoji['defs'][ $name ] : $token;
          }

          if ( ! isset( $emoji['shortcuts'][ $token ] ) ) {
            return $token;
          }

          // Emoticons need a space, punctuation or the edge on both sides (no ":/" in "http://").
          $before = $at > 0 ? substr( $part, 0, $at ) : '';
          $after  = substr( $part, $at + strlen( $token ) );

          if ( ( '' !== $before && ! preg_match( '/[\p{Z}\p{P}\p{Cc}]$/u', $before ) )
            || ( '' !== $after && ! preg_match( '/^[\p{Z}\p{P}\p{Cc}]/u', $after ) ) ) {
            return $token;
          }

          return $emoji['defs'][ $emoji['shortcuts'][ $token ] ];
        },
        $part,
        -1,
        $count,
        PREG_OFFSET_CAPTURE
      );
    }

    return $out;
  }

  /**
   * Load the emoji map and compile one pattern for names and emoticons.
   *
   * @return array{defs: array, shortcuts: array, pattern: string}
   */
  private static function emoji() {
    if ( null !== self::$emoji ) {
      return self::$emoji;
    }

    $data = include BULLETINWP_PLUGIN_PATH . 'core/third-party/emoji-data.php';

    // Parsedown escapes "<" and ">" in text, so emoticons like <3 also match escaped.
    foreach ( $data['shortcuts'] as $shortcut => $name ) {
      $escaped = htmlspecialchars( $shortcut, ENT_NOQUOTES );

      if ( $escaped !== $shortcut ) {
        $data['shortcuts'][ $escaped ] = $name;
      }
    }

    $names = array_map( function ( $name ) {
      return ':' . $name . ':';
    }, array_keys( $data['defs'] ) );
    $names = array_merge( $names, array_keys( $data['shortcuts'] ) );

    // Longest first, like markdown-it-emoji, so ":-)" wins over ":-".
    usort( $names, function ( $a, $b ) {
      return strlen( $b ) - strlen( $a );
    } );

    self::$emoji = array(
      'defs'      => $data['defs'],
      'shortcuts' => $data['shortcuts'],
      'pattern'   => $names ? '/' . implode( '|', array_map( function ( $name ) {
        return preg_quote( $name, '/' );
      }, $names ) ) . '/u' : '',
    );

    return self::$emoji;
  }
}
