<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\EmbedHosts;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Turns the text of a reward into the HTML a viewer gets: video addresses, shortcodes, then a strict filter. */
class RewardText
{
	/** The reward as shown in an opened box. */
	public static function render(string $content): string
	{
		return self::kses(\do_shortcode(\wpautop(self::embed($content, true))));
	}

	/** Fills WordPress's oEmbed cache once, at save, so a visitor's render makes no request. Never fails. */
	public static function warm(string $content): void
	{
		self::embed($content, false);
	}

	/** HTML filter of a reward: the post tags plus allowed iframes only. */
	public static function kses(string $html): string
	{
		$tags = \wp_kses_allowed_html('post');
		$tags['iframe'] = array(
			'src'             => true,
			'width'           => true,
			'height'          => true,
			'title'           => true,
			'allow'           => true,
			'allowfullscreen' => true,
			'frameborder'     => true,
			'loading'         => true,
			'referrerpolicy'  => true,
		);
		$html = \wp_kses($html, $tags);
		$stripped = \preg_replace_callback(
			'#<iframe\b[^>]*>(?:.*?</iframe\s*>)?#is',
			function ($match) {
				$tag = new \WP_HTML_Tag_Processor($match[0]);
				if ($tag->next_tag('iframe')) {
					$src = $tag->get_attribute('src');
					if (\is_string($src) && EmbedHosts::allowed($src)) {
						return $match[0];
					}
				}
				return '';
			},
			$html
		);
		return null === $stripped ? '' : $stripped;
	}

	/**
	 * @param bool $useCache true at render: only a cached entry is served, nothing is fetched nor stored. false at save:
	 *                       the provider is asked again, a cached failure included, and a failure never replaces a cached player.
	 */
	private static function embed(string $content, bool $useCache): string
	{
		if (empty($GLOBALS['wp_embed']) || !\is_object($GLOBALS['wp_embed'])) {
			return $content;
		}
		$embed = $GLOBALS['wp_embed'];
		$usecache = $embed->usecache;
		$embed->usecache = $useCache;
		$ttl = function () {
			return 0;
		};
		// One cache entry whatever the page: without a post, WP_Embed keeps it in its own oembed_cache post.
		$post = isset($GLOBALS['post']) ? $GLOBALS['post'] : null;
		$postId = isset($embed->post_ID) ? $embed->post_ID : null;
		unset($GLOBALS['post']);
		$embed->post_ID = null;
		// At render, an address no save resolved stays a link: no provider is asked, and no failure is stored
		// that would hide the player a later save could still get.
		$noFetch = function () {
			return false;
		};
		$noFailureStored = function ($empty, $post) {
			return $empty || (isset($post['post_type']) && 'oembed_cache' === $post['post_type']);
		};
		if ($useCache) {
			\add_filter('pre_oembed_result', $noFetch, PHP_INT_MAX);
			\add_filter('wp_insert_post_empty_content', $noFailureStored, PHP_INT_MAX, 2);
		} else {
			\add_filter('oembed_ttl', $ttl, 99);
		}
		try {
			$out = $embed->autoembed($content);
		} catch (\Throwable $e) {
			$out = $content;
		}
		\remove_filter('pre_oembed_result', $noFetch, PHP_INT_MAX);
		\remove_filter('wp_insert_post_empty_content', $noFailureStored, PHP_INT_MAX);
		\remove_filter('oembed_ttl', $ttl, 99);
		$embed->usecache = $usecache;
		$embed->post_ID = $postId;
		if (null !== $post) {
			$GLOBALS['post'] = $post;
		}
		return \is_string($out) ? $out : $content;
	}
}
