<?php
/**
 * A small Markdown renderer for notes: CommonMark's blocks and inlines plus
 * GitHub's tables, strikethrough, task lists and bare links. Everything is
 * escaped first, so raw HTML shows as text. Task list items carry the
 * source line they came from, so they can be ticked from the dashboard.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Markdown {

	/** @var array Reference links: label => [url, title]. */
	private $refs = array();

	/** @var array Rendered inline pieces, kept out of the way of the emphasis rules. */
	private $stash = array();

	/**
	 * Markdown to HTML.
	 *
	 * @param string $text Markdown.
	 * @return string
	 */
	public static function render( $text ) {
		$md    = new self();
		$lines = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $n => $line ) {
			$lines[] = array( str_replace( "\t", '    ', $line ), $n );
		}
		$lines = $md->take_references( $lines );
		return $md->blocks( $lines );
	}

	/** Whether a line is a task list line ("- [ ] …", "1. [x] …" or a bare "[ ] …"). */
	public static function task_pattern() {
		return '/^(\s*(?:(?:[-+*]|\d{1,9}[.)])\s+)?)\[( |x|X)\]/';
	}

	/* ------------------------------------------------------------------
	 * Blocks
	 * ------------------------------------------------------------------ */

	/** Removes "[label]: url" lines (outside code) and remembers them. */
	private function take_references( $lines ) {
		$out   = array();
		$fence = '';
		foreach ( $lines as $line ) {
			if ( preg_match( '/^ {0,3}(`{3,}|~{3,})/', $line[0], $m ) ) {
				if ( '' === $fence ) {
					$fence = $m[1];
				} elseif ( $m[1][0] === $fence[0] && strlen( $m[1] ) >= strlen( $fence ) ) {
					$fence = '';
				}
			}
			if ( '' === $fence && preg_match( '/^ {0,3}\[([^\]]+)\]:\s*<?(\S+?)>?(?:\s+(?:"([^"]*)"|\'([^\']*)\'|\(([^)]*)\)))?\s*$/', $line[0], $m ) ) {
				$label = $this->label( $m[1] );
				if ( ! isset( $this->refs[ $label ] ) ) {
					$title                = isset( $m[3] ) && '' !== $m[3] ? $m[3] : ( isset( $m[4] ) && '' !== $m[4] ? $m[4] : ( isset( $m[5] ) ? $m[5] : '' ) );
					$this->refs[ $label ] = array( $m[2], $title );
				}
				continue;
			}
			$out[] = $line;
		}
		return $out;
	}

	private function label( $text ) {
		return strtolower( trim( preg_replace( '/\s+/', ' ', $text ) ) );
	}

	/**
	 * Block-level parse of some lines.
	 *
	 * @param array $lines [text, source line] pairs.
	 * @param bool  $tight In a tight list item: paragraphs without <p>.
	 * @return string
	 */
	private function blocks( $lines, $tight = false ) {
		$html  = '';
		$count = count( $lines );
		$i     = 0;
		while ( $i < $count ) {
			$text = $lines[ $i ][0];

			if ( '' === trim( $text ) ) {
				++$i;
				continue;
			}

			// Fenced code.
			if ( preg_match( '/^( {0,3})(`{3,}|~{3,})\s*([^`\s]*)[^`]*$/', $text, $m ) ) {
				$indent = strlen( $m[1] );
				$code   = array();
				++$i;
				while ( $i < $count && ! preg_match( '/^ {0,3}' . preg_quote( $m[2][0], '/' ) . '{' . strlen( $m[2] ) . ',}\s*$/', $lines[ $i ][0] ) ) {
					$code[] = preg_replace( '/^ {0,' . $indent . '}/', '', $lines[ $i ][0] );
					++$i;
				}
				++$i; // Closing fence.
				$class = '' !== $m[3] ? ' class="language-' . esc_attr( $m[3] ) . '"' : '';
				$html .= '<pre><code' . $class . '>' . esc_html( implode( "\n", $code ) ) . '</code></pre>';
				continue;
			}

			// Indented code.
			if ( preg_match( '/^ {4}/', $text ) ) {
				$code = array();
				while ( $i < $count && ( preg_match( '/^ {4}/', $lines[ $i ][0] ) || '' === trim( $lines[ $i ][0] ) ) ) {
					$code[] = substr( $lines[ $i ][0], 4 );
					++$i;
				}
				while ( $code && '' === trim( end( $code ) ) ) {
					array_pop( $code );
				}
				$html .= '<pre><code>' . esc_html( implode( "\n", $code ) ) . '</code></pre>';
				continue;
			}

			// ATX heading.
			if ( preg_match( '/^ {0,3}(#{1,6})(?:\s+(.*?))?(?:\s+#+)?\s*$/', $text, $m ) ) {
				$level = strlen( $m[1] );
				$html .= '<h' . $level . '>' . $this->inline( isset( $m[2] ) ? $m[2] : '' ) . '</h' . $level . '>';
				++$i;
				continue;
			}

			// Horizontal rule.
			if ( $this->is_rule( $text ) ) {
				$html .= '<hr>';
				++$i;
				continue;
			}

			// Blockquote.
			if ( preg_match( '/^ {0,3}>/', $text ) ) {
				$inner = array();
				while ( $i < $count ) {
					$line = $lines[ $i ][0];
					if ( preg_match( '/^ {0,3}> ?(.*)$/', $line, $m ) ) {
						$inner[] = array( $m[1], $lines[ $i ][1] );
					} elseif ( '' !== trim( $line ) && $inner && '' !== trim( end( $inner )[0] ) && ! $this->starts_block( $line ) ) {
						$inner[] = $lines[ $i ]; // Lazy continuation.
					} else {
						break;
					}
					++$i;
				}
				$html .= '<blockquote>' . $this->blocks( $inner ) . '</blockquote>';
				continue;
			}

			// List.
			if ( $this->list_marker( $text ) ) {
				$html .= $this->parse_list( $lines, $i );
				continue;
			}

			// Table: a header row with pipes, then a delimiter row.
			if ( false !== strpos( $text, '|' ) && $i + 1 < $count && $this->is_table_rule( $lines[ $i + 1 ][0] ) ) {
				$html .= $this->parse_table( $lines, $i );
				continue;
			}

			// Paragraph (or setext heading).
			$para = array();
			while ( $i < $count ) {
				$line = $lines[ $i ][0];
				if ( '' === trim( $line ) ) {
					break;
				}
				if ( $para && preg_match( '/^ {0,3}(=+|-+)\s*$/', $line, $m ) ) {
					$level = '=' === $m[1][0] ? 1 : 2;
					$html .= '<h' . $level . '>' . $this->inline( implode( "\n", $para ) ) . '</h' . $level . '>';
					$para  = array();
					++$i;
					continue 2;
				}
				if ( $para && $this->starts_block( $line ) ) {
					break;
				}
				$para[] = ltrim( $line );
				++$i;
			}
			if ( $para ) {
				$body  = $this->inline( implode( "\n", $para ) );
				$html .= $tight ? $body : '<p>' . $body . '</p>';
			}
		}
		return $html;
	}

	/** Whether a line starts something that ends a paragraph. */
	private function starts_block( $line ) {
		return preg_match( '/^ {0,3}(#{1,6}(\s|$)|>|`{3,}|~{3,})/', $line ) || $this->is_rule( $line ) || $this->list_marker( $line );
	}

	private function is_rule( $line ) {
		return (bool) preg_match( '/^ {0,3}([-*_])(\s*\1){2,}\s*$/', $line );
	}

	private function is_table_rule( $line ) {
		return false !== strpos( $line, '-' ) && (bool) preg_match( '/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/', $line );
	}

	/**
	 * A list item's marker, if the line starts one.
	 *
	 * @return array|false [indent, marker, content indent, rest, ordered, start]
	 */
	private function list_marker( $line ) {
		if ( preg_match( '/^( {0,3})([-+*]|(\d{1,9})[.)])( {1,4}|$)(.*)$/', $line, $m ) ) {
			if ( $this->is_rule( $line ) ) {
				return false;
			}
			$gap = '' === $m[5] ? 1 : strlen( $m[4] );
			return array(
				'indent'  => strlen( $m[1] ),
				'marker'  => '' !== $m[3] ? substr( $m[2], -1 ) : $m[2],
				'content' => strlen( $m[1] ) + strlen( $m[2] ) + $gap,
				'rest'    => $m[5],
				'ordered' => '' !== $m[3],
				'start'   => '' !== $m[3] ? (int) $m[3] : 1,
			);
		}
		// A bare "[ ] task" line, as notes have always allowed.
		if ( preg_match( '/^( {0,3})(\[( |x|X)\].*)$/', $line, $m ) ) {
			return array(
				'indent'  => strlen( $m[1] ),
				'marker'  => '[',
				'content' => strlen( $m[1] ),
				'rest'    => $m[2],
				'ordered' => false,
				'start'   => 1,
			);
		}
		return false;
	}

	private function parse_list( $lines, &$i ) {
		$count = count( $lines );
		$first = $this->list_marker( $lines[ $i ][0] );
		$items = array();
		$loose = false;
		$blank = false;

		while ( $i < $count ) {
			$marker = $this->list_marker( $lines[ $i ][0] );
			if ( ! $marker || $marker['marker'] !== $first['marker'] || $marker['indent'] > $first['indent'] + 3 ) {
				break;
			}
			if ( $blank && $items ) {
				$loose = true;
			}
			$item  = array(
				'line'  => $lines[ $i ][1],
				'lines' => array( array( $marker['rest'], $lines[ $i ][1] ) ),
			);
			$width = $marker['content'];
			$blank = false;
			++$i;
			while ( $i < $count ) {
				$line = $lines[ $i ][0];
				if ( '' === trim( $line ) ) {
					$blank           = true;
					$item['lines'][] = array( '', $lines[ $i ][1] );
					++$i;
					continue;
				}
				$indent = strlen( $line ) - strlen( ltrim( $line, ' ' ) );
				if ( $indent >= $width && $width > 0 ) {
					if ( $blank ) {
						$item['inner_blank'] = true;
					}
					$item['lines'][] = array( substr( $line, $width ), $lines[ $i ][1] );
					$blank           = false;
					++$i;
					continue;
				}
				if ( ! $blank && ! $this->starts_block( $line ) && ! $this->list_marker( $line ) ) {
					$item['lines'][] = array( ltrim( $line ), $lines[ $i ][1] ); // Lazy continuation.
					++$i;
					continue;
				}
				break;
			}
			while ( count( $item['lines'] ) > 1 && '' === trim( end( $item['lines'] )[0] ) ) {
				array_pop( $item['lines'] );
			}
			if ( ! empty( $item['inner_blank'] ) ) {
				$loose = true;
			}
			$items[] = $item;
		}

		$tag   = $first['ordered'] ? 'ol' : 'ul';
		$start = $first['ordered'] && 1 !== $first['start'] ? ' start="' . (int) $first['start'] . '"' : '';
		$tasks = 0;
		$body  = '';
		foreach ( $items as $item ) {
			$task = '';
			$cls  = '';
			if ( preg_match( '/^\[( |x|X)\](?:\s+|$)(.*)$/', $item['lines'][0][0], $m ) ) {
				$done                 = ' ' !== $m[1];
				++$tasks;
				$item['lines'][0][0]  = $m[2];
				$cls                  = ' class="advdw-task' . ( $done ? ' is-done' : '' ) . '"';
				$task                 = '<input type="checkbox" class="advdw-note-check" data-line="' . (int) $item['line'] . '"' . ( $done ? ' checked' : '' ) . '> ';
			}
			$inner = $this->blocks( $item['lines'], ! $loose );
			if ( $task ) {
				$inner = '<label>' . $task . '<span>' . $inner . '</span></label>';
			}
			$body .= '<li' . $cls . '>' . $inner . '</li>';
		}
		$class = count( $items ) === $tasks ? ' class="advdw-note-checklist"' : '';
		return '<' . $tag . $start . $class . '>' . $body . '</' . $tag . '>';
	}

	private function parse_table( $lines, &$i ) {
		$split = function ( $row ) {
			$row = trim( $row );
			$row = preg_replace( '/^\||(?<!\\\\)\|$/', '', $row );
			// Split on pipes that aren't escaped or inside code.
			$cells = array();
			$cell  = '';
			$code  = false;
			$len   = strlen( $row );
			for ( $c = 0; $c < $len; $c++ ) {
				$ch = $row[ $c ];
				if ( '\\' === $ch && $c + 1 < $len && '|' === $row[ $c + 1 ] ) {
					$cell .= '|';
					++$c;
					continue;
				}
				if ( '`' === $ch ) {
					$code = ! $code;
				}
				if ( '|' === $ch && ! $code ) {
					$cells[] = trim( $cell );
					$cell    = '';
					continue;
				}
				$cell .= $ch;
			}
			$cells[] = trim( $cell );
			return $cells;
		};

		$head   = $split( $lines[ $i ][0] );
		$aligns = array();
		foreach ( $split( $lines[ $i + 1 ][0] ) as $rule ) {
			$left     = ':' === substr( $rule, 0, 1 );
			$right    = ':' === substr( $rule, -1 );
			$aligns[] = $left && $right ? 'center' : ( $right ? 'right' : ( $left ? 'left' : '' ) );
		}
		$i    += 2;
		$cols  = count( $head );
		$cell  = function ( $tag, $text, $n ) use ( $aligns ) {
			$align = isset( $aligns[ $n ] ) && $aligns[ $n ] ? ' class="is-' . $aligns[ $n ] . '"' : '';
			return '<' . $tag . $align . '>' . $this->inline( $text ) . '</' . $tag . '>';
		};
		$html = '<div class="advdw-note-table"><table><thead><tr>';
		foreach ( $head as $n => $text ) {
			$html .= $cell( 'th', $text, $n );
		}
		$html .= '</tr></thead><tbody>';
		$count = count( $lines );
		while ( $i < $count && '' !== trim( $lines[ $i ][0] ) && ! $this->starts_block( $lines[ $i ][0] ) ) {
			$row   = $split( $lines[ $i ][0] );
			$html .= '<tr>';
			for ( $n = 0; $n < $cols; $n++ ) {
				$html .= $cell( 'td', isset( $row[ $n ] ) ? $row[ $n ] : '', $n );
			}
			$html .= '</tr>';
			++$i;
		}
		return $html . '</tbody></table></div>';
	}

	/* ------------------------------------------------------------------
	 * Inlines
	 * ------------------------------------------------------------------ */

	/** Keeps rendered HTML aside, returning a marker that no rule touches. */
	private function keep( $html ) {
		$this->stash[] = $html;
		return "\x1A" . ( count( $this->stash ) - 1 ) . "\x1A";
	}

	private function restore( $text ) {
		// Pieces can contain other pieces, so repeat until none are left.
		for ( $n = 0; $n < 10 && false !== strpos( $text, "\x1A" ); $n++ ) {
			$text = preg_replace_callback(
				'/\x1A(\d+)\x1A/',
				function ( $m ) {
					return isset( $this->stash[ (int) $m[1] ] ) ? $this->stash[ (int) $m[1] ] : '';
				},
				$text
			);
		}
		return $text;
	}

	/**
	 * Inline Markdown to HTML.
	 *
	 * @param string $text Raw text.
	 * @param bool   $in_link Inside link text: no nested links.
	 * @return string
	 */
	private function inline( $text, $in_link = false ) {
		$text = str_replace( "\x1A", '', $text );
		$out  = '';
		$len  = strlen( $text );
		$i    = 0;
		while ( $i < $len ) {
			$ch = $text[ $i ];

			// Backslash escapes and hard breaks.
			if ( '\\' === $ch && $i + 1 < $len ) {
				$next = $text[ $i + 1 ];
				if ( "\n" === $next ) {
					$out .= $this->keep( '<br>' ) . "\n";
					$i   += 2;
					continue;
				}
				if ( false !== strpos( '!"#$%&\'()*+,-./:;<=>?@[\\]^_`{|}~', $next ) ) {
					$out .= $this->keep( esc_html( $next ) );
					$i   += 2;
					continue;
				}
			}

			// Code span.
			if ( '`' === $ch ) {
				$run = strspn( $text, '`', $i );
				$end = strpos( $text, str_repeat( '`', $run ), $i + $run );
				while ( false !== $end && $end + $run < $len && '`' === $text[ $end + $run ] ) {
					$end = strpos( $text, str_repeat( '`', $run ), $end + strspn( $text, '`', $end ) );
				}
				if ( false !== $end ) {
					$code = str_replace( "\n", ' ', substr( $text, $i + $run, $end - $i - $run ) );
					if ( strlen( $code ) > 2 && ' ' === $code[0] && ' ' === substr( $code, -1 ) && '' !== trim( $code ) ) {
						$code = substr( $code, 1, -1 );
					}
					$out .= $this->keep( '<code>' . esc_html( $code ) . '</code>' );
					$i    = $end + $run;
					continue;
				}
				$out .= str_repeat( '`', $run );
				$i   += $run;
				continue;
			}

			// Autolink: <https://…> or <name@example.com>.
			if ( '<' === $ch && preg_match( '/\G<((?:https?|ftp|mailto):[^\s<>]+|[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,})>/', $text, $m, 0, $i ) ) {
				$url  = false !== strpos( $m[1], '@' ) && false === strpos( $m[1], ':' ) ? 'mailto:' . $m[1] : $m[1];
				$out .= $this->keep( $this->link( $url, esc_html( $m[1] ), '' ) );
				$i   += strlen( $m[0] );
				continue;
			}

			// Links and images.
			if ( '[' === $ch || ( '!' === $ch && $i + 1 < $len && '[' === $text[ $i + 1 ] ) ) {
				$found = $this->link_at( $text, $i, $in_link );
				if ( $found ) {
					$out .= $this->keep( $found[0] );
					$i   += $found[1];
					continue;
				}
			}

			$out .= $ch;
			++$i;
		}

		// Two spaces before a line end: a hard break.
		$out = preg_replace( '/ {2,}\n/', $this->keep( '<br>' ) . "\n", $out );
		$out = preg_replace( '/ +\n/', "\n", $out );

		$out = esc_html( $out );
		$out = $this->emphasis( $out );
		if ( ! $in_link ) {
			$out = make_clickable( $out );
		}
		return $this->restore( $out );
	}

	/** Bold, italic and strikethrough, on already escaped text. */
	private function emphasis( $text ) {
		$rules = array(
			'/(?<![\\\\*])\*\*\*(?=\S)(.+?)(?<=\S)\*\*\*(?!\*)/s'                       => '<strong><em>$1</em></strong>',
			'/(?<![A-Za-z0-9_])___(?=\S)(.+?)(?<=\S)___(?![A-Za-z0-9_])/s'              => '<strong><em>$1</em></strong>',
			'/(?<!\*)\*\*(?=\S)(.+?)(?<=\S)\*\*(?!\*)/s'                                => '<strong>$1</strong>',
			'/(?<![A-Za-z0-9_])__(?=\S)(.+?)(?<=\S)__(?![A-Za-z0-9_])/s'                => '<strong>$1</strong>',
			'/(?<!\*)\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?!\*)/s'                            => '<em>$1</em>',
			'/(?<![A-Za-z0-9_])_(?=[^\s_])(.+?)(?<=[^\s_])_(?![A-Za-z0-9_])/s'          => '<em>$1</em>',
			'/(?<!~)~~(?=\S)(.+?)(?<=\S)~~(?!~)/s'                                      => '<del>$1</del>',
		);
		foreach ( $rules as $pattern => $replace ) {
			$text = preg_replace( $pattern, $replace, $text );
		}
		return $text;
	}

	/**
	 * A link or image starting at $i, if there is one.
	 *
	 * @return array|null [html, length]
	 */
	private function link_at( $text, $i, $in_link ) {
		$image = '!' === $text[ $i ];
		$open  = $image ? $i + 1 : $i;
		if ( $in_link && ! $image ) {
			return null;
		}

		// The bracketed text, allowing nested brackets.
		$depth = 0;
		$len   = strlen( $text );
		$close = -1;
		for ( $c = $open; $c < $len; $c++ ) {
			if ( '\\' === $text[ $c ] ) {
				++$c;
				continue;
			}
			if ( '`' === $text[ $c ] ) {
				$end = strpos( $text, '`', $c + 1 );
				$c   = false === $end ? $c : $end;
				continue;
			}
			if ( '[' === $text[ $c ] ) {
				++$depth;
			} elseif ( ']' === $text[ $c ] && 0 === --$depth ) {
				$close = $c;
				break;
			}
		}
		if ( $close < 0 ) {
			return null;
		}
		$inner = substr( $text, $open + 1, $close - $open - 1 );
		$after = substr( $text, $close + 1 );
		$url   = null;
		$title = '';
		$used  = $close + 1 - $i;

		if ( preg_match( '/^\(\s*(?:<([^>]*)>|((?:[^\s()\\\\]|\\\\.|\((?:[^\s()\\\\]|\\\\.)*\))*))(?:\s+(?:"([^"]*)"|\'([^\']*)\'|\(([^)]*)\)))?\s*\)/', $after, $m ) ) {
			$url   = '' !== $m[1] ? $m[1] : ( isset( $m[2] ) ? $m[2] : '' );
			$title = isset( $m[3] ) && '' !== $m[3] ? $m[3] : ( isset( $m[4] ) && '' !== $m[4] ? $m[4] : ( isset( $m[5] ) ? $m[5] : '' ) );
			$used += strlen( $m[0] );
		} elseif ( preg_match( '/^\[([^\]]*)\]/', $after, $m ) ) {
			$label = $this->label( '' === $m[1] ? $inner : $m[1] );
			if ( isset( $this->refs[ $label ] ) ) {
				list( $url, $title ) = $this->refs[ $label ];
				$used               += strlen( $m[0] );
			}
		} elseif ( isset( $this->refs[ $this->label( $inner ) ] ) ) {
			list( $url, $title ) = $this->refs[ $this->label( $inner ) ];
		}
		if ( null === $url ) {
			return null;
		}
		$url = preg_replace( '/\\\\(.)/', '$1', $url );

		if ( $image ) {
			$src = esc_url( $url, array( 'http', 'https' ) );
			if ( ! $src ) {
				return array( esc_html( $inner ), $used );
			}
			$alt = wp_strip_all_tags( $this->inline( $inner, true ) );
			return array( '<img src="' . $src . '" alt="' . esc_attr( $alt ) . '"' . ( '' !== $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . ' loading="lazy">', $used );
		}
		return array( $this->link( $url, $this->inline( $inner, true ), $title ), $used );
	}

	private function link( $url, $html, $title ) {
		$href = esc_url( $url, array( 'http', 'https', 'mailto', 'ftp', 'tel' ) );
		if ( ! $href ) {
			return $html;
		}
		return '<a href="' . $href . '"' . ( '' !== $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . ' rel="nofollow noopener">' . $html . '</a>';
	}

	/** Tags and attributes the rendered HTML uses, for wp_kses. */
	public static function allowed() {
		$plain = array();
		$class = array( 'class' => true );
		return array(
			'p'          => $class,
			'br'         => $plain,
			'h1'         => $plain,
			'h2'         => $plain,
			'h3'         => $plain,
			'h4'         => $plain,
			'h5'         => $plain,
			'h6'         => $plain,
			'strong'     => $plain,
			'em'         => $plain,
			'del'        => $plain,
			'code'       => $class,
			'pre'        => $plain,
			'blockquote' => $plain,
			'hr'         => $plain,
			'ul'         => $class,
			'ol'         => array(
				'class' => true,
				'start' => true,
			),
			'li'         => $class,
			'label'      => $plain,
			'span'       => $plain,
			'input'      => array(
				'type'      => true,
				'class'     => true,
				'data-line' => true,
				'checked'   => true,
			),
			'div'        => $class,
			'table'      => $plain,
			'thead'      => $plain,
			'tbody'      => $plain,
			'tr'         => $plain,
			'th'         => $class,
			'td'         => $class,
			'a'          => array(
				'href'  => true,
				'rel'   => true,
				'title' => true,
			),
			'img'        => array(
				'src'     => true,
				'alt'     => true,
				'title'   => true,
				'loading' => true,
			),
		);
	}
}
