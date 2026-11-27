<?php
/**
 * A small HTML to Markdown converter for the content of posts and pages.
 *
 * @package TBE_GEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Converts the HTML that WordPress produces into readable Markdown.
 */
class TBE_GEO_HTML_To_Markdown {

	/**
	 * Elements that are dropped with their content.
	 */
	const SKIP = array( 'script', 'style', 'noscript', 'template', 'svg', 'form', 'button', 'input', 'select', 'textarea', 'nav', 'head' );

	/**
	 * Base URL used to make links absolute.
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Constructor.
	 *
	 * @param string $base Base URL for relative links.
	 */
	public function __construct( $base ) {
		$this->base = $base;
	}

	/**
	 * Converts an HTML fragment.
	 *
	 * @param string $html HTML.
	 * @return string Markdown.
	 */
	public function convert( $html ) {
		if ( '' === trim( $html ) ) {
			return '';
		}
		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8"><!DOCTYPE html><html><body><div id="tbe-geo-root">' . $html . '</div></body></html>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$root = $doc->getElementById( 'tbe-geo-root' );
		if ( ! $root ) {
			return '';
		}
		$markdown = $this->blocks( $root, 0 );
		$markdown = preg_replace( "/\n{3,}/", "\n\n", $markdown );
		return trim( $markdown ) . "\n";
	}

	/**
	 * Converts the children of a node as a sequence of blocks.
	 *
	 * @param DOMNode $node  Node.
	 * @param int     $depth List depth.
	 * @return string
	 */
	private function blocks( DOMNode $node, $depth ) {
		$out    = '';
		$inline = '';
		foreach ( $node->childNodes as $child ) {
			if ( $this->is_inline( $child ) ) {
				$inline .= $this->inline( $child );
				continue;
			}
			if ( '' !== trim( $inline ) ) {
				$out   .= $this->tidy_inline( $inline ) . "\n\n";
				$inline = '';
			}
			$out .= $this->block( $child, $depth );
		}
		if ( '' !== trim( $inline ) ) {
			$out .= $this->tidy_inline( $inline ) . "\n\n";
		}
		return $out;
	}

	/**
	 * Whether a node is inline content.
	 *
	 * @param DOMNode $node Node.
	 * @return bool
	 */
	private function is_inline( DOMNode $node ) {
		if ( XML_TEXT_NODE === $node->nodeType ) {
			return true;
		}
		if ( XML_ELEMENT_NODE !== $node->nodeType ) {
			return false;
		}
		return in_array( strtolower( $node->nodeName ), array( 'a', 'strong', 'b', 'em', 'i', 'code', 'span', 'br', 'img', 'abbr', 'time', 'small', 'sub', 'sup', 'mark', 'cite', 'q', 'u', 's', 'del', 'ins', 'kbd', 'label' ), true );
	}

	/**
	 * Converts a block element.
	 *
	 * @param DOMNode $node  Node.
	 * @param int     $depth List depth.
	 * @return string
	 */
	private function block( DOMNode $node, $depth ) {
		if ( XML_ELEMENT_NODE !== $node->nodeType ) {
			return '';
		}
		$tag = strtolower( $node->nodeName );
		if ( in_array( $tag, self::SKIP, true ) || $this->is_hidden( $node ) ) {
			return '';
		}
		switch ( $tag ) {
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				$level = (int) substr( $tag, 1 );
				return str_repeat( '#', $level ) . ' ' . $this->tidy_inline( $this->inline_children( $node ) ) . "\n\n";
			case 'p':
				$text = $this->tidy_inline( $this->inline_children( $node ) );
				return '' === $text ? '' : $text . "\n\n";
			case 'ul':
			case 'ol':
				return $this->list_block( $node, $depth ) . ( 0 === $depth ? "\n" : '' );
			case 'blockquote':
				$inner = trim( $this->blocks( $node, 0 ) );
				return preg_replace( '/^/m', '> ', $inner ) . "\n\n";
			case 'pre':
				$code = $node->textContent;
				$lang = '';
				foreach ( $node->getElementsByTagName( 'code' ) as $code_el ) {
					if ( preg_match( '/language-([a-z0-9]+)/i', (string) $code_el->getAttribute( 'class' ), $m ) ) {
						$lang = strtolower( $m[1] );
					}
					break;
				}
				return '```' . $lang . "\n" . rtrim( $code ) . "\n```\n\n";
			case 'hr':
				return "* * *\n\n";
			case 'table':
				return $this->table( $node );
			case 'figure':
				$out = '';
				foreach ( $node->childNodes as $child ) {
					if ( XML_ELEMENT_NODE === $child->nodeType && 'figcaption' === strtolower( $child->nodeName ) ) {
						$caption = $this->tidy_inline( $this->inline_children( $child ) );
						if ( '' !== $caption ) {
							$out .= '*' . $caption . "*\n\n";
						}
						continue;
					}
					$out .= $this->is_inline( $child ) ? ( '' === trim( $this->inline( $child ) ) ? '' : $this->tidy_inline( $this->inline( $child ) ) . "\n\n" ) : $this->block( $child, $depth );
				}
				return $out;
			case 'dl':
				$out = '';
				foreach ( $node->childNodes as $child ) {
					if ( XML_ELEMENT_NODE !== $child->nodeType ) {
						continue;
					}
					$text = $this->tidy_inline( $this->inline_children( $child ) );
					$out .= 'dt' === strtolower( $child->nodeName ) ? '**' . $text . "**\n" : $text . "\n\n";
				}
				return $out;
			case 'iframe':
				$src = $this->absolute( (string) $node->getAttribute( 'src' ) );
				if ( '' === $src ) {
					return '';
				}
				$title = trim( (string) $node->getAttribute( 'title' ) );
				return '[' . ( '' !== $title ? $title : $src ) . '](' . $src . ")\n\n";
			default:
				return $this->blocks( $node, $depth );
		}
	}

	/**
	 * Converts a list, with nested lists indented.
	 *
	 * @param DOMNode $node  List.
	 * @param int     $depth Depth.
	 * @return string
	 */
	private function list_block( DOMNode $node, $depth ) {
		$ordered = 'ol' === strtolower( $node->nodeName );
		$start   = $ordered && $node->attributes->getNamedItem( 'start' ) ? (int) $node->getAttribute( 'start' ) : 1;
		$indent  = str_repeat( '  ', $depth );
		$out     = '';
		$n       = $start;
		foreach ( $node->childNodes as $item ) {
			if ( XML_ELEMENT_NODE !== $item->nodeType || 'li' !== strtolower( $item->nodeName ) ) {
				continue;
			}
			$marker = $ordered ? $n . '. ' : '- ';
			$inline = '';
			$nested = '';
			foreach ( $item->childNodes as $child ) {
				$name = XML_ELEMENT_NODE === $child->nodeType ? strtolower( $child->nodeName ) : '';
				if ( 'ul' === $name || 'ol' === $name ) {
					$nested .= $this->list_block( $child, $depth + 1 );
				} elseif ( $this->is_inline( $child ) ) {
					$inline .= $this->inline( $child );
				} else {
					$inline .= ' ' . trim( preg_replace( '/\s+/', ' ', $this->blocks( $child, $depth + 1 ) ) ) . ' ';
				}
			}
			$out .= $indent . $marker . $this->tidy_inline( $inline ) . "\n" . $nested;
			++$n;
		}
		return $out;
	}

	/**
	 * Converts a table to a Markdown table.
	 *
	 * @param DOMNode $table Table.
	 * @return string
	 */
	private function table( DOMNode $table ) {
		$rows = array();
		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$cells = array();
			foreach ( $tr->childNodes as $cell ) {
				if ( XML_ELEMENT_NODE === $cell->nodeType && in_array( strtolower( $cell->nodeName ), array( 'td', 'th' ), true ) ) {
					$text    = $this->tidy_inline( $this->inline_children( $cell ) );
					$cells[] = str_replace( '|', '\|', '' === $text ? $this->tidy_inline( preg_replace( '/\s+/', ' ', $this->blocks( $cell, 0 ) ) ) : $text );
				}
			}
			if ( $cells ) {
				$rows[] = $cells;
			}
		}
		if ( ! $rows ) {
			return '';
		}
		$width = max( array_map( 'count', $rows ) );
		$out   = '';
		$caption = $table->getElementsByTagName( 'caption' )->item( 0 );
		if ( $caption ) {
			$out .= '**' . $this->tidy_inline( $this->inline_children( $caption ) ) . "**\n\n";
		}
		foreach ( $rows as $i => $cells ) {
			$cells = array_pad( $cells, $width, '' );
			$out  .= '| ' . implode( ' | ', $cells ) . " |\n";
			if ( 0 === $i ) {
				$out .= '|' . str_repeat( ' --- |', $width ) . "\n";
			}
		}
		return $out . "\n";
	}

	/**
	 * Converts the children of a node as inline content.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function inline_children( DOMNode $node ) {
		$out = '';
		foreach ( $node->childNodes as $child ) {
			$out .= $this->is_inline( $child ) ? $this->inline( $child ) : ' ' . trim( preg_replace( '/\s+/', ' ', $this->block( $child, 0 ) ) ) . ' ';
		}
		return $out;
	}

	/**
	 * Converts an inline node.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function inline( DOMNode $node ) {
		if ( XML_TEXT_NODE === $node->nodeType ) {
			return $this->escape( preg_replace( '/\s+/u', ' ', $node->textContent ) );
		}
		if ( XML_ELEMENT_NODE !== $node->nodeType || $this->is_hidden( $node ) ) {
			return '';
		}
		$tag = strtolower( $node->nodeName );
		switch ( $tag ) {
			case 'br':
				return "  \n";
			case 'strong':
			case 'b':
				return $this->wrap( $this->inline_children( $node ), '**' );
			case 'em':
			case 'i':
			case 'cite':
				return $this->wrap( $this->inline_children( $node ), '*' );
			case 'del':
			case 's':
				return $this->wrap( $this->inline_children( $node ), '~~' );
			case 'code':
			case 'kbd':
				$text = preg_replace( '/\s+/', ' ', $node->textContent );
				return '' === trim( $text ) ? '' : '`' . str_replace( '`', '\`', $text ) . '`';
			case 'img':
				$src = $this->absolute( (string) $node->getAttribute( 'src' ) );
				if ( '' === $src ) {
					return '';
				}
				$alt = trim( preg_replace( '/\s+/', ' ', (string) $node->getAttribute( 'alt' ) ) );
				return '![' . str_replace( array( '[', ']' ), array( '\[', '\]' ), $alt ) . '](' . $src . ')';
			case 'a':
				$text = trim( $this->inline_children( $node ) );
				$href = $this->absolute( (string) $node->getAttribute( 'href' ) );
				if ( '' === $href || '' === $text || 0 === strpos( $href, 'javascript:' ) ) {
					return $text;
				}
				return '[' . $text . '](' . str_replace( array( ' ', ')' ), array( '%20', '%29' ), $href ) . ')';
			default:
				return $this->inline_children( $node );
		}
	}

	/**
	 * Wraps text in a marker, keeping the surrounding spaces outside.
	 *
	 * @param string $text   Text.
	 * @param string $marker Marker.
	 * @return string
	 */
	private function wrap( $text, $marker ) {
		if ( '' === trim( $text ) ) {
			return $text;
		}
		preg_match( '/^(\s*)(.*?)(\s*)$/us', $text, $m );
		return $m[1] . $marker . $m[2] . $marker . $m[3];
	}

	/**
	 * Escapes characters that Markdown would read as formatting.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function escape( $text ) {
		$text = preg_replace( '/([\\\\`*\[\]])/', '\\\\$1', $text );
		return preg_replace( '/(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])/u', '\\_', $text );
	}

	/**
	 * Collapses spaces in inline content and trims it.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function tidy_inline( $text ) {
		$lines = explode( "  \n", $text );
		$lines = array_map(
			static function ( $line ) {
				return trim( preg_replace( '/[ \t\x{00A0}]+/u', ' ', str_replace( "\n", ' ', $line ) ) );
			},
			$lines
		);
		$text = implode( "  \n", $lines );
		// A line that starts like a list or a heading would change meaning.
		return preg_replace( '/^(#{1,6} |[-+] |\d+\. )/m', '\\\\$1', trim( $text ) );
	}

	/**
	 * Whether an element is hidden from everyone.
	 *
	 * @param DOMNode $node Element.
	 * @return bool
	 */
	private function is_hidden( DOMNode $node ) {
		if ( ! $node instanceof DOMElement ) {
			return false;
		}
		if ( $node->hasAttribute( 'hidden' ) || 'true' === $node->getAttribute( 'aria-hidden' ) ) {
			return true;
		}
		$style = strtolower( str_replace( ' ', '', (string) $node->getAttribute( 'style' ) ) );
		return false !== strpos( $style, 'display:none' );
	}

	/**
	 * Makes a URL absolute.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function absolute( $url ) {
		$url = trim( $url );
		if ( '' === $url || 0 === strpos( $url, '#' ) && '' === $this->base ) {
			return $url;
		}
		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $url ) ) {
			return $url;
		}
		if ( 0 === strpos( $url, '//' ) ) {
			return 'https:' . $url;
		}
		if ( 0 === strpos( $url, '#' ) ) {
			return $this->base . $url;
		}
		$home = untrailingslashit( home_url() );
		if ( 0 === strpos( $url, '/' ) ) {
			$parts = wp_parse_url( $home );
			return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . $url;
		}
		return trailingslashit( $this->base ) . $url;
	}
}
