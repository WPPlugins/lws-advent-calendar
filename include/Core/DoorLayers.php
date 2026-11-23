<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The door content split into layers the theme styles draw: inside, two leaves, image, face, tags. */
class DoorLayers
{
	const ICONS = 12;

	/**
	 * @param string $door the Free door: its label span and its state span.
	 * @param array $o 'caption' (the label holds the merchant's text), 'state', 'missed', 'gift' (plain text, opened boxes only), 'icon' (box id), 'size' (null or
	 *   array('d' => array(w, h), 'm' => array(w, h)) in cells), 'todayLabel', 'openLabel', 'missedLabel'.
	 */
	public static function compose(string $door, array $o): string
	{
		if (!\preg_match('#<span class="lws-advent-calendar__label">.*?</span>#s', $door, $label)
			|| !\preg_match('#<span class="lws-advent-calendar__state">.*?</span>#s', $door, $state)) {
			return $door;
		}
		$o += array('caption' => false, 'state' => '', 'missed' => false, 'gift' => '', 'icon' => 0, 'size' => null, 'todayLabel' => '', 'openLabel' => '', 'missedLabel' => '');
		$icon = 'lwsp-ico lwsp-ico--' . ((int) $o['icon'] % self::ICONS);

		$gift = '';
		$said = '';
		if ('opened' === $o['state'] && '' !== (string) $o['gift']) {
			$gift = '<span class="lwsp-gift">' . self::escape((string) $o['gift']) . '</span>';
			// The inside layer is hidden from screen readers: the gift is told after the state.
			$said = ' <span class="lwsp-said">' . self::escape((string) $o['gift']) . '</span>';
		}

		$tag = '';
		if ($o['missed']) {
			$tag = ' <span class="lwsp-tag lwsp-tag--missed">' . self::escape((string) $o['missedLabel']) . '</span>';
		} elseif ('openable' === $o['state']) {
			$tag = '<span class="lwsp-tag lwsp-tag--today" aria-hidden="true">' . self::escape((string) $o['todayLabel']) . '</span>'
				. '<span class="lwsp-tag lwsp-tag--go" aria-hidden="true">' . self::escape((string) $o['openLabel']) . '</span>';
		}

		return ($o['missed'] ? '<span class="lwsp-flag-missed" aria-hidden="true"></span>' : '')
			. '<span class="lwsp-inside" aria-hidden="true"><span class="' . $icon . '"></span>' . $gift . '</span>'
			. '<span class="lwsp-leaf lwsp-leaf--a" aria-hidden="true"></span><span class="lwsp-leaf lwsp-leaf--b" aria-hidden="true"></span>'
			. '<span class="lwsp-image" aria-hidden="true"></span>'
			. self::size($o['size'])
			. '<span class="lwsp-face' . ($o['caption'] ? ' lwsp-face--caption' : '') . '">' . $label[0] . '<span class="' . $icon . '" aria-hidden="true"></span>' . $tag . '</span>'
			. ' ' . $state[0] . $said;
	}

	/** @return string the marker the grid reads to span a box over more cells, '' for a one-cell box. */
	private static function size($size): string
	{
		$classes = '';
		foreach (array('d', 'm') as $layout) {
			foreach (array('w', 'h') as $axis => $letter) {
				$cells = isset($size[$layout][$axis]) ? (int) $size[$layout][$axis] : 1;
				if ($cells > 1) {
					$classes .= ' lwsp-' . $layout . $letter . $cells;
				}
			}
		}
		return '' === $classes ? '' : '<span class="lwsp-size' . $classes . '" aria-hidden="true"></span>';
	}

	private static function escape(string $text): string
	{
		return \htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
	}
}
