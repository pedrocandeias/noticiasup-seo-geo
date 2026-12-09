<?php
/** Adapted from noticiasupv3/includes/core/geo-analysis.php. See README.md. */
defined( 'ABSPATH' ) || exit;
/**
 * GEO — Generative Engine Optimization analysis.
 *
 * Scores how well an article is shaped to be retrieved, chunked and quoted by
 * answer engines (ChatGPT, Perplexity, Google AI Overviews, Gemini). Unlike
 * classic SEO, which optimises for a ranked list of links, GEO optimises for a
 * passage being lifted out of the page and cited inside a generated answer.
 *
 * This file is the single source of truth for the score. The editor meta box
 * calls it over AJAX, save_post persists it, and the overview screen re-runs it
 * in batches — all through nupsg_geo_analyze().
 *
 * Everything here is pure computation: no admin markup, no I/O beyond reading
 * the post it was handed.
 */

define( 'NUPSG_GEO_META_KEY',     '_noticiasup_geo_score' );
define( 'NUPSG_GEO_REPORT_KEY',   '_noticiasup_geo_report' );
define( 'NUPSG_GEO_UPDATED_KEY',  '_noticiasup_geo_updated' );

/**
 * Post types that get a GEO score.
 */
function nupsg_geo_post_types() {
	return apply_filters( 'nupsg_geo_post_types', array( 'post', 'oportunidades', 'nos-por-la', 'pessoas-da-up' ) );
}

/**
 * Band for a score: key, human label, colour.
 */
function nupsg_geo_grade( $score ) {
	$score = (int) $score;
	if ( $score >= 80 ) {
		return array( 'key' => 'bom',       'label' => __( 'Bom', 'noticiasup-seo-geo' ),       'color' => '#00a32a' );
	}
	if ( $score >= 55 ) {
		return array( 'key' => 'razoavel',  'label' => __( 'Razoável', 'noticiasup-seo-geo' ),  'color' => '#dba617' );
	}
	return array( 'key' => 'fraco', 'label' => __( 'Fraco', 'noticiasup-seo-geo' ), 'color' => '#d63638' );
}

// ── Text utilities ────────────────────────────────────────────────────────────

function _nupsg_geo_strlen( $s ) {
	return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
}

/**
 * Normalise post_content into analysable HTML: no block comments, no
 * shortcodes, no script/style bodies, paragraphs guaranteed.
 */
function _nupsg_geo_prepare_html( $content ) {
	$html = (string) $content;
	$html = preg_replace( '#<(script|style)[^>]*>[\s\S]*?</\1>#i', '', $html );
	$html = preg_replace( '#<!--[\s\S]*?-->#', '', $html );
	$html = strip_shortcodes( $html );
	// Classic content stored as raw text with blank lines gets its paragraphs back.
	if ( stripos( $html, '<p' ) === false && stripos( $html, '<h' ) === false ) {
		$html = wpautop( $html );
	}
	return $html;
}

/**
 * Readable plain text from HTML, with block boundaries kept as newlines.
 */
function _nupsg_geo_text( $html ) {
	$t = preg_replace( '#<(br|/p|/h[1-6]|/li|/div|/blockquote|/td|/tr)[^>]*>#i', "\n", $html );
	$t = wp_strip_all_tags( $t );
	$t = html_entity_decode( $t, ENT_QUOTES, 'UTF-8' );
	$t = str_replace( array( "\xc2\xa0" ), ' ', $t );
	$t = preg_replace( '/[ \t]+/u', ' ', $t );
	$t = preg_replace( '/\n{2,}/u', "\n\n", $t );
	return trim( $t );
}

function _nupsg_geo_words( $text ) {
	if ( trim( $text ) === '' ) {
		return 0;
	}
	return preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\'’\-]*/u', $text );
}

/**
 * Sentences, as plain strings. Abbreviations are not special-cased: the checks
 * that use this read averages, so the odd split costs nothing.
 */
function _nupsg_geo_sentences( $text ) {
	$parts = preg_split( '/(?<=[.!?…])[\s\n]+/u', $text );
	if ( ! is_array( $parts ) ) {
		return array();
	}
	$out = array();
	foreach ( $parts as $p ) {
		$p = trim( $p );
		if ( $p !== '' ) {
			$out[] = $p;
		}
	}
	return $out;
}

/**
 * Portuguese attribution verbs — the words that turn a quotation into a
 * citable, sourced statement.
 */
function _nupsg_geo_attribution_pattern() {
	return '/\b(afirm[ao]u?|diss?e|diz|explic[ao]u?|refer[ei]u?|sublinh[ao]u?|consider[ao]u?|defend[eu]u?|acrescent[ao]u?|cont[ao]u?|garant[ei]u?|apont[ao]u?|not[ao]u?|salient[ao]u?|adiant[ao]u?|revel[ao]u?|declar[ao]u?|fris[ao]u?|destac[ao]u?|lembr[ao]u?|record[ao]u?|admit[ei]u?|segundo|de acordo com)\b/iu';
}

// ── Individual checks ─────────────────────────────────────────────────────────
//
// Each returns array( ratio, hint, detail ). ratio is 0..1 and is multiplied by
// the check's weight. The hint is what the writer should actually do next.

function _nupsg_geo_check_lead( $paragraphs ) {
	$lead = '';
	foreach ( $paragraphs as $p ) {
		if ( _nupsg_geo_words( $p ) >= 5 ) {
			$lead = $p;
			break;
		}
	}
	if ( $lead === '' ) {
		return array( 0, __( 'Escreva um primeiro parágrafo que responda à pergunta do título em 25 a 65 palavras. É o bloco que os motores generativos citam.', 'noticiasup-seo-geo' ), __( 'Sem lead', 'noticiasup-seo-geo' ) );
	}
	$w      = _nupsg_geo_words( $lead );
	$detail = sprintf( _n( '%d palavra', '%d palavras', $w, 'noticiasup-seo-geo' ), $w );

	if ( $w >= 25 && $w <= 65 ) {
		return array( 1, __( 'O lead responde de forma auto-suficiente. Confirme que faz sentido lido isoladamente, sem o título.', 'noticiasup-seo-geo' ), $detail );
	}
	if ( $w > 65 && $w <= 90 ) {
		return array( 0.5, __( 'Lead um pouco longo. Corte para 25–65 palavras — o excerto citado tem de caber inteiro na resposta gerada.', 'noticiasup-seo-geo' ), $detail );
	}
	if ( $w >= 15 && $w < 25 ) {
		return array( 0.5, __( 'Lead curto de mais para responder sozinho. Acrescente o quê, quem e quando em 25–65 palavras.', 'noticiasup-seo-geo' ), $detail );
	}
	return array( 0.15, __( 'Reescreva o lead: 25 a 65 palavras que respondam directamente ao título, sem depender do resto do artigo.', 'noticiasup-seo-geo' ), $detail );
}

function _nupsg_geo_check_headings( $headings, $words ) {
	$n = count( $headings );
	if ( $words < 250 ) {
		return array( 1, __( 'Artigo curto — não precisa de subtítulos para ser fragmentado.', 'noticiasup-seo-geo' ), __( 'Artigo curto', 'noticiasup-seo-geo' ) );
	}
	$needed = max( 2, (int) floor( $words / 300 ) );
	$detail = sprintf( __( '%1$d de %2$d recomendados', 'noticiasup-seo-geo' ), $n, $needed );
	$ratio  = $needed > 0 ? min( 1, $n / $needed ) : 1;
	if ( $ratio >= 0.85 ) {
		return array( $ratio, __( 'Boa segmentação: cada secção pode ser recuperada isoladamente.', 'noticiasup-seo-geo' ), $detail );
	}
	return array( $ratio, sprintf( __( 'Divida o texto com subtítulos H2. Para este comprimento, aponte a %d. Cada secção passa a ser um bloco recuperável.', 'noticiasup-seo-geo' ), $needed ), $detail );
}

function _nupsg_geo_check_question_headings( $headings ) {
	if ( ! $headings ) {
		return array( 0, __( 'Sem subtítulos. Comece por criar secções e formule pelo menos uma como pergunta.', 'noticiasup-seo-geo' ), __( 'Sem subtítulos', 'noticiasup-seo-geo' ) );
	}
	$pattern = '/(\?|^\s*(o que|que|quem|quando|onde|porque|porquê|por que|como|quanto[as]?|qual|quais|para que|vale a pena))/iu';
	$hits    = 0;
	foreach ( $headings as $h ) {
		if ( preg_match( $pattern, trim( $h ) ) ) {
			$hits++;
		}
	}
	$detail = sprintf( _n( '%d pergunta', '%d perguntas', $hits, 'noticiasup-seo-geo' ), $hits );
	if ( $hits >= 2 ) {
		return array( 1, __( 'Vários subtítulos em forma de pergunta — é assim que casam com o que o leitor escreve no motor.', 'noticiasup-seo-geo' ), $detail );
	}
	if ( $hits === 1 ) {
		return array( 0.7, __( 'Um subtítulo em forma de pergunta. Converta mais um ou dois para cobrir outras formulações da mesma dúvida.', 'noticiasup-seo-geo' ), $detail );
	}
	return array( 0, __( 'Reformule um subtítulo como pergunta ("Quem pode candidatar-se?", "Quando arranca?"). Os motores generativos comparam a pergunta do utilizador com estes subtítulos.', 'noticiasup-seo-geo' ), $detail );
}

function _nupsg_geo_check_chunks( $sections ) {
	if ( ! $sections ) {
		return array( 0.5, __( 'Sem secções identificáveis.', 'noticiasup-seo-geo' ), '' );
	}
	$longest = 0;
	foreach ( $sections as $s ) {
		$w = _nupsg_geo_words( $s );
		if ( $w > $longest ) {
			$longest = $w;
		}
	}
	$detail = sprintf( __( 'maior secção: %d palavras', 'noticiasup-seo-geo' ), $longest );
	if ( $longest <= 250 ) {
		return array( 1, __( 'Todas as secções cabem numa janela de recuperação.', 'noticiasup-seo-geo' ), $detail );
	}
	if ( $longest <= 400 ) {
		return array( 0.5, __( 'Há uma secção acima de 250 palavras. Parta-a em duas — blocos longos são recuperados truncados e perdem o contexto.', 'noticiasup-seo-geo' ), $detail );
	}
	return array( 0.15, __( 'Secção muito longa. Divida em blocos de 150–250 palavras, cada um com o seu subtítulo.', 'noticiasup-seo-geo' ), $detail );
}

function _nupsg_geo_check_facts( $text, $words ) {
	$numbers = preg_match_all( '/\d+(?:[.,\s]\d+)*\s*(?:%|€|\$)?/u', $text );
	$months  = preg_match_all( '/\b(janeiro|fevereiro|março|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro)\b/iu', $text );
	$found   = (int) $numbers + (int) $months;
	$target  = max( 3, (int) round( $words / 150 ) );
	$ratio   = $target > 0 ? min( 1, $found / $target ) : 1;
	$detail  = sprintf( __( '%1$d dados para %2$d recomendados', 'noticiasup-seo-geo' ), $found, $target );

	if ( $ratio >= 0.85 ) {
		return array( $ratio, __( 'Densidade de dados concretos suficiente — números e datas são o que os modelos citam textualmente.', 'noticiasup-seo-geo' ), $detail );
	}
	return array( $ratio, __( 'Acrescente números, percentagens, datas e valores concretos. Uma frase com um dado verificável é muito mais citável do que uma afirmação genérica.', 'noticiasup-seo-geo' ), $detail );
}

function _nupsg_geo_check_quotes( $html, $text ) {
	$has_blockquote = (bool) preg_match( '#<blockquote#i', $html );
	$quoted         = preg_match_all( '/[«“"]([^«»“”"]{20,})[»”"]/u', $text );
	$has_attr       = (bool) preg_match( _nupsg_geo_attribution_pattern(), $text );

	if ( ( $has_blockquote || $quoted > 0 ) && $has_attr ) {
		return array( 1, __( 'Declarações citadas e atribuídas — dá ao modelo uma fonte a nomear.', 'noticiasup-seo-geo' ), __( 'Com citação atribuída', 'noticiasup-seo-geo' ) );
	}
	if ( $has_blockquote || $quoted > 0 ) {
		return array( 0.5, __( 'Há citações, mas sem verbo de atribuição próximo. Escreva quem disse o quê ("explica X, da Faculdade Y").', 'noticiasup-seo-geo' ), __( 'Citação sem atribuição', 'noticiasup-seo-geo' ) );
	}
	if ( $has_attr ) {
		return array( 0.4, __( 'Há atribuição mas nenhuma citação directa. Uma frase entre aspas, com nome e cargo, é material citável.', 'noticiasup-seo-geo' ), __( 'Atribuição sem citação', 'noticiasup-seo-geo' ) );
	}
	return array( 0, __( 'Inclua pelo menos uma declaração entre aspas com o nome e o cargo de quem a fez.', 'noticiasup-seo-geo' ), __( 'Sem citações', 'noticiasup-seo-geo' ) );
}

function _nupsg_geo_check_sources( $html ) {
	$home = wp_parse_url( home_url(), PHP_URL_HOST );
	$n    = 0;
	if ( preg_match_all( '#<a\b[^>]*href=["\']([^"\']+)["\']#i', $html, $m ) ) {
		foreach ( $m[1] as $href ) {
			if ( ! preg_match( '#^https?://#i', $href ) ) {
				continue;
			}
			$host = wp_parse_url( $href, PHP_URL_HOST );
			if ( $host && $home && strcasecmp( $host, $home ) !== 0 ) {
				$n++;
			}
		}
	}
	$detail = sprintf( _n( '%d ligação externa', '%d ligações externas', $n, 'noticiasup-seo-geo' ), $n );
	if ( $n >= 2 ) {
		return array( 1, __( 'Fontes externas ligadas — reforça a verificabilidade que os motores generativos privilegiam.', 'noticiasup-seo-geo' ), $detail );
	}
	if ( $n === 1 ) {
		return array( 0.6, __( 'Só uma fonte externa. Ligue também ao documento, estudo ou página oficial que sustenta os dados.', 'noticiasup-seo-geo' ), $detail );
	}
	return array( 0, __( 'Ligue às fontes originais (estudo, comunicado, página oficial). Sem elas o artigo é uma afirmação isolada.', 'noticiasup-seo-geo' ), $detail );
}

function _nupsg_geo_check_entities( $text ) {
	$has_org = (bool) preg_match( '/\b(Universidade do Porto|U\.\s?Porto|UPorto)\b/iu', $text );

	// A capitalised pair, optionally joined by a Portuguese nobiliary particle.
	// The stop list keeps institution and place names ("Universidade do Porto",
	// "Faculdade de Engenharia") from being read as a person.
	$stop = 'Universidade|Faculdade|Instituto|Centro|Campus|Reitoria|Escola|Departamento'
		. '|Serviços|Câmara|Ministério|Governo|Comissão|Associação|Fundação|Hospital'
		. '|Laboratório|Museu|Biblioteca|Programa|Projecto|Projeto|Plano|Conselho'
		. '|Direção|Direcção|Gabinete|Agência|Unidade|Grupo|Rede|Prémio|Congresso'
		. '|Encontro|Semana|Casa|Edifício|Rua|Avenida|Praça|Portugal|Europa'
		. '|Porto|Lisboa|Braga|Coimbra|Norte|Sul|Este|Oeste';
	$has_person = (bool) preg_match(
		'/\b(?!(?:' . $stop . ')\b)\p{Lu}\p{Ll}{2,}(?:\s+(?:de|da|do|dos|das|e))?\s+\p{Lu}\p{Ll}{2,}/u',
		$text
	);

	$ratio = ( $has_org ? 0.5 : 0 ) + ( $has_person ? 0.5 : 0 );
	if ( $ratio >= 1 ) {
		return array( 1, __( 'A instituição e as pessoas estão nomeadas por extenso — o excerto continua a fazer sentido fora da página.', 'noticiasup-seo-geo' ), __( 'Instituição e pessoas nomeadas', 'noticiasup-seo-geo' ) );
	}
	if ( ! $has_org && $has_person ) {
		return array( 0.5, __( 'Escreva "Universidade do Porto" por extenso pelo menos uma vez. Um bloco citado sem a instituição perde a origem.', 'noticiasup-seo-geo' ), __( 'Falta a instituição', 'noticiasup-seo-geo' ) );
	}
	if ( $has_org && ! $has_person ) {
		return array( 0.5, __( 'Identifique as pessoas com nome completo e cargo, em vez de "o investigador" ou "a equipa".', 'noticiasup-seo-geo' ), __( 'Falta nome de pessoa', 'noticiasup-seo-geo' ) );
	}
	return array( 0, __( 'Nomeie a instituição por extenso e as pessoas com nome completo e cargo.', 'noticiasup-seo-geo' ), __( 'Entidades por identificar', 'noticiasup-seo-geo' ) );
}

function _nupsg_geo_check_lists( $html, $words ) {
	if ( preg_match( '#<(ul|ol|table)\b#i', $html ) ) {
		return array( 1, __( 'Listas ou tabelas presentes — formatos que os modelos extraem quase sem perdas.', 'noticiasup-seo-geo' ), __( 'Com lista ou tabela', 'noticiasup-seo-geo' ) );
	}
	if ( $words < 400 ) {
		return array( 1, __( 'Artigo curto — não precisa de listas.', 'noticiasup-seo-geo' ), __( 'Artigo curto', 'noticiasup-seo-geo' ) );
	}
	return array( 0.4, __( 'Converta uma enumeração do texto (requisitos, datas, passos) numa lista. É o formato mais fácil de extrair correctamente.', 'noticiasup-seo-geo' ), __( 'Sem lista', 'noticiasup-seo-geo' ) );
}

function _nupsg_geo_check_sentences( $text ) {
	$sentences = _nupsg_geo_sentences( $text );
	$n         = count( $sentences );
	if ( $n === 0 ) {
		return array( 0, __( 'Sem texto para analisar.', 'noticiasup-seo-geo' ), '' );
	}
	$total = 0;
	$long  = 0;
	foreach ( $sentences as $s ) {
		$w      = _nupsg_geo_words( $s );
		$total += $w;
		if ( $w > 40 ) {
			$long++;
		}
	}
	$avg        = $total / $n;
	$long_ratio = $long / $n;
	$detail     = sprintf( __( 'média de %1$d palavras, %2$d frase(s) acima de 40', 'noticiasup-seo-geo' ), (int) round( $avg ), $long );

	if ( $avg <= 22 && $long_ratio <= 0.10 ) {
		return array( 1, __( 'Frases auto-contidas — cada uma pode ser citada por si.', 'noticiasup-seo-geo' ), $detail );
	}
	if ( $avg <= 28 && $long_ratio <= 0.20 ) {
		return array( 0.5, __( 'Algumas frases longas de mais. Parta-as: uma ideia por frase sobrevive melhor à extracção.', 'noticiasup-seo-geo' ), $detail );
	}
	return array( 0.15, __( 'Frases longas e encadeadas. Reduza para uma média de 20 palavras — frases curtas são citadas inteiras, as longas são truncadas.', 'noticiasup-seo-geo' ), $detail );
}

function _nupsg_geo_check_meta( $title, $excerpt ) {
	$tl = _nupsg_geo_strlen( trim( $title ) );
	$el = _nupsg_geo_strlen( trim( wp_strip_all_tags( $excerpt ) ) );

	$title_ok = ( $tl >= 35 && $tl <= 75 ) ? 0.5 : ( $tl > 0 ? 0.2 : 0 );
	$exc_ok   = ( $el >= 60 && $el <= 250 ) ? 0.5 : ( $el > 0 ? 0.2 : 0 );
	$ratio    = $title_ok + $exc_ok;
	$detail   = sprintf( __( 'título %1$d car., resumo %2$d car.', 'noticiasup-seo-geo' ), $tl, $el );

	if ( $ratio >= 1 ) {
		return array( 1, __( 'Título e resumo com dimensão útil para servirem de âncora à resposta gerada.', 'noticiasup-seo-geo' ), $detail );
	}
	if ( $el === 0 ) {
		return array( $ratio, __( 'Preencha o resumo/subtítulo (60–250 caracteres). É o texto que resume o artigo quando ele é indexado fora da página.', 'noticiasup-seo-geo' ), $detail );
	}
	return array( $ratio, __( 'Ajuste o título para 35–75 caracteres e o resumo para 60–250. Fora destas margens são cortados na indexação.', 'noticiasup-seo-geo' ), $detail );
}

function _nupsg_geo_check_images( $html, $post_id ) {
	$total = preg_match_all( '#<img\b[^>]*>#i', $html, $m );
	$with  = 0;
	if ( $total ) {
		foreach ( $m[0] as $img ) {
			if ( preg_match( '#\balt=["\']([^"\']*)["\']#i', $img, $a ) && trim( $a[1] ) !== '' ) {
				$with++;
			}
		}
	}
	// The featured image counts too: it is the one an aggregator picks up.
	if ( $post_id && has_post_thumbnail( $post_id ) ) {
		$total++;
		$alt = get_post_meta( get_post_thumbnail_id( $post_id ), '_wp_attachment_image_alt', true );
		if ( trim( (string) $alt ) !== '' ) {
			$with++;
		}
	}
	if ( $total === 0 ) {
		return array( 1, __( 'Sem imagens — nada a descrever.', 'noticiasup-seo-geo' ), __( 'Sem imagens', 'noticiasup-seo-geo' ) );
	}
	$ratio  = $with / $total;
	$detail = sprintf( __( '%1$d de %2$d com texto alternativo', 'noticiasup-seo-geo' ), $with, $total );
	if ( $ratio >= 0.99 ) {
		return array( 1, __( 'Todas as imagens descritas — é por aí que o conteúdo visual entra na resposta gerada.', 'noticiasup-seo-geo' ), $detail );
	}
	return array( $ratio, __( 'Preencha o texto alternativo das imagens. Sem ele, a imagem é invisível para o motor.', 'noticiasup-seo-geo' ), $detail );
}

// ── Orchestration ─────────────────────────────────────────────────────────────

/**
 * Run the full analysis.
 *
 * @param array $args title, content, excerpt, post_id.
 * @return array score, grade, checks, words.
 */
function nupsg_geo_analyze( $args = array() ) {
	$args = wp_parse_args( $args, array(
		'title'   => '',
		'content' => '',
		'excerpt' => '',
		'post_id' => 0,
	) );

	$html = _nupsg_geo_prepare_html( $args['content'] );
	$text = _nupsg_geo_text( $html );
	$words = _nupsg_geo_words( $text );

	// Paragraphs, in document order.
	$paragraphs = array();
	if ( preg_match_all( '#<p\b[^>]*>([\s\S]*?)</p>#i', $html, $pm ) ) {
		foreach ( $pm[1] as $p ) {
			$p = _nupsg_geo_text( $p );
			if ( $p !== '' ) {
				$paragraphs[] = $p;
			}
		}
	}
	if ( ! $paragraphs && $text !== '' ) {
		$paragraphs = array_values( array_filter( array_map( 'trim', explode( "\n", $text ) ) ) );
	}

	// Headings (H2/H3) and the body of text that follows each one.
	$headings = array();
	if ( preg_match_all( '#<h([23])\b[^>]*>([\s\S]*?)</h\1>#i', $html, $hm ) ) {
		foreach ( $hm[2] as $h ) {
			$h = _nupsg_geo_text( $h );
			if ( $h !== '' ) {
				$headings[] = $h;
			}
		}
	}
	$sections = array_values( array_filter( array_map( '_nupsg_geo_text', preg_split( '#<h[23]\b[^>]*>#i', $html ) ), function ( $s ) {
		return $s !== '';
	} ) );

	$definitions = array(
		'lead' => array(
			'label'  => __( 'Resposta directa no lead', 'noticiasup-seo-geo' ),
			'weight' => 12,
			'result' => _nupsg_geo_check_lead( $paragraphs ),
		),
		'headings' => array(
			'label'  => __( 'Estrutura em secções', 'noticiasup-seo-geo' ),
			'weight' => 10,
			'result' => _nupsg_geo_check_headings( $headings, $words ),
		),
		'question_headings' => array(
			'label'  => __( 'Subtítulos em forma de pergunta', 'noticiasup-seo-geo' ),
			'weight' => 8,
			'result' => _nupsg_geo_check_question_headings( $headings ),
		),
		'chunks' => array(
			'label'  => __( 'Secções de tamanho extraível', 'noticiasup-seo-geo' ),
			'weight' => 8,
			'result' => _nupsg_geo_check_chunks( $sections ),
		),
		'facts' => array(
			'label'  => __( 'Densidade de dados concretos', 'noticiasup-seo-geo' ),
			'weight' => 12,
			'result' => _nupsg_geo_check_facts( $text, $words ),
		),
		'quotes' => array(
			'label'  => __( 'Citações atribuídas', 'noticiasup-seo-geo' ),
			'weight' => 10,
			'result' => _nupsg_geo_check_quotes( $html, $text ),
		),
		'sources' => array(
			'label'  => __( 'Fontes externas ligadas', 'noticiasup-seo-geo' ),
			'weight' => 8,
			'result' => _nupsg_geo_check_sources( $html ),
		),
		'entities' => array(
			'label'  => __( 'Entidades identificadas', 'noticiasup-seo-geo' ),
			'weight' => 8,
			'result' => _nupsg_geo_check_entities( $text ),
		),
		'lists' => array(
			'label'  => __( 'Listas ou tabelas', 'noticiasup-seo-geo' ),
			'weight' => 6,
			'result' => _nupsg_geo_check_lists( $html, $words ),
		),
		'sentences' => array(
			'label'  => __( 'Frases auto-contidas', 'noticiasup-seo-geo' ),
			'weight' => 6,
			'result' => _nupsg_geo_check_sentences( $text ),
		),
		'meta' => array(
			'label'  => __( 'Título e resumo', 'noticiasup-seo-geo' ),
			'weight' => 7,
			'result' => _nupsg_geo_check_meta( $args['title'], $args['excerpt'] ),
		),
		'images' => array(
			'label'  => __( 'Texto alternativo nas imagens', 'noticiasup-seo-geo' ),
			'weight' => 5,
			'result' => _nupsg_geo_check_images( $html, (int) $args['post_id'] ),
		),
	);

	$checks = array();
	$earned = 0;
	$total  = 0;

	foreach ( $definitions as $id => $def ) {
		list( $ratio, $hint, $detail ) = $def['result'];
		$ratio  = max( 0, min( 1, (float) $ratio ) );
		$points = $def['weight'] * $ratio;
		$earned += $points;
		$total  += $def['weight'];

		if ( $ratio >= 0.85 ) {
			$status = 'pass';
		} elseif ( $ratio >= 0.4 ) {
			$status = 'warn';
		} else {
			$status = 'fail';
		}

		$checks[] = array(
			'id'     => $id,
			'label'  => $def['label'],
			'weight' => $def['weight'],
			'ratio'  => round( $ratio, 3 ),
			'points' => round( $points, 1 ),
			'status' => $status,
			'hint'   => $hint,
			'detail' => $detail,
		);
	}

	$score = $total > 0 ? (int) round( ( $earned / $total ) * 100 ) : 0;

	// An empty draft scores 0 rather than inheriting the "artigo curto" and
	// "sem imagens" exemptions, which would otherwise show green ticks over
	// nothing. Every check reports as unmet until there is text to judge.
	if ( $words < 20 ) {
		$score = 0;
		foreach ( $checks as $i => $c ) {
			$checks[ $i ]['ratio']  = 0;
			$checks[ $i ]['points'] = 0;
			$checks[ $i ]['status'] = 'fail';
			$checks[ $i ]['detail'] = __( 'Sem conteúdo', 'noticiasup-seo-geo' );
		}
	}

	return apply_filters( 'nupsg_geo_report', array(
		'score'  => $score,
		'grade'  => nupsg_geo_grade( $score ),
		'checks' => $checks,
		'words'  => $words,
	), $args );
}

/**
 * Analyse a saved post.
 */
function nupsg_geo_analyze_post( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return null;
	}
	return nupsg_geo_analyze( array(
		'title'   => $post->post_title,
		'content' => $post->post_content,
		'excerpt' => $post->post_excerpt,
		'post_id' => $post->ID,
	) );
}

/**
 * Persist a report so the posts list and the overview screen can read it
 * without re-analysing.
 */
function nupsg_geo_store( $post_id, $report ) {
	if ( ! $report ) {
		return;
	}
	$compact = array();
	foreach ( $report['checks'] as $c ) {
		$compact[ $c['id'] ] = $c['status'];
	}
	update_post_meta( $post_id, NUPSG_GEO_META_KEY, (int) $report['score'] );
	update_post_meta( $post_id, NUPSG_GEO_REPORT_KEY, $compact );
	update_post_meta( $post_id, NUPSG_GEO_UPDATED_KEY, current_time( 'mysql' ) );
}

/**
 * Stored score, or null when the post has never been analysed.
 */
function nupsg_geo_get_score( $post_id ) {
	$raw = get_post_meta( $post_id, NUPSG_GEO_META_KEY, true );
	return ( $raw === '' || $raw === false || $raw === null ) ? null : (int) $raw;
}
