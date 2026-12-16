<?php
/**
 * Built-in search benchmark (Settings → Search index), for measurements on the
 * site's own server, for example the Hostinger dev site.
 *
 * - Live benchmark: 40 generic questions (and 5 unrelated ones) are answered
 *   against the site's own Knowledge Base with the 1.4.0 index and with the
 *   1.3.0 search. Latency (p50, p95, max) and peak memory are reported.
 *   Nothing is stored as a conversation; no data leaves the server.
 * - Synthetic benchmark: an isolated synthetic Knowledge Base in separate
 *   tables ({prefix}aicxa_bench_*), labelled "[Synthetic benchmark]", generated
 *   from a built-in word list (no real content), searched only by this tool,
 *   and removed with one action.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search benchmark.
 */
final class AICXA_Search_Benchmark {

	const OPTION_STATE = 'aicxa_bench_state';

	/** Allowed synthetic sizes (passages). */
	const SIZES = array( 1000, 5000, 20000 );

	/** Synthetic topics: "service names" for synthetic pages. */
	const TOPICS = array( 'local seo', 'email marketing', 'managed hosting', 'custom websites', 'pay per click', 'social media', 'graphic design', 'video production', 'podcast editing', 'marketing consulting', 'content writing', 'link building', 'technical audit', 'conversion optimization', 'online reviews', 'ecommerce stores', 'mobile apps', 'cloud backups', 'firewall protection', 'domain names', 'ssl certificates', 'payment gateways', 'inventory software', 'payroll services', 'tax preparation', 'bookkeeping', 'interior painting', 'roof repair', 'lawn care', 'pest control', 'plumbing repair', 'hvac maintenance', 'window cleaning', 'carpet cleaning', 'dog grooming', 'yoga classes', 'personal training', 'meal delivery', 'wedding photography', 'event catering' );

	/** Attributes mixed into synthetic text and questions. */
	const FACETS = array( 'price', 'cost', 'hours', 'warranty', 'process', 'timeline', 'requirements', 'benefits', 'guarantee', 'support' );

	/** Background vocabulary (common English words). */
	const WORDS = 'the of and to a in is that for it as with was on be at by this have from or one had not but what all were when we there can an your which their said if do will each about how up out them then she many some so these would other into has more her two like him see time could no make than first been its who now people my made over did down only way find use may water long little very after words called just where most know get through back much before go good new write our used me man too any day same right look think also around another came come work three word must because does part even place well such here take why things help put years different away again off went old number great tell men say small every found still between name should home big give air line set own under read last never us left end along while might next sound below saw something thought both few those always looked show large often together asked house world going want school important until form food keep children feet land side without boy once animals life enough took sometimes four head above kind began almost live page got earth need far hand high year mother light parts country father let night following picture being study second eyes soon times story boys since white days ever paper hard near sentence better best across during today others however sure means knew try told young miles sun ways thing whole hear example heard several change answer room sea against top turned learn point city play toward five using himself usually money seen car morning order service customer quality team project plan office local family business client price support hours schedule area member program system market product design report data process online contact free offer include provide trusted simple fast easy experience professional';

	/**
	 * Generic questions for the live benchmark.
	 *
	 * @return array{0:string[],1:string[]} Questions, unrelated questions.
	 */
	public static function live_questions() {
		$questions = array( 'What are your opening hours?', 'Where is your office?', 'How can I contact you?', 'What services do you offer?', 'How much does it cost?', 'Do you offer a free consultation?', 'What is your phone number?', 'Do you have a warranty?', 'How long does it take?', 'What payment methods do you accept?', 'Do you work with small businesses?', 'Can I get a quote?', 'What areas do you serve?', 'Who founded the company?', 'Do you offer discounts?', 'What is your refund policy?', 'How do I get started?', 'What makes you different?', 'Do you have reviews?', 'Are you open on weekends?', 'What is included in the service?', 'Do you offer support after the project?', 'How do I book an appointment?', 'What are your prices?', 'Do you ship internationally?', 'How do I track my order?', 'What is your return policy?', 'Do you have a guarantee?', 'Can you help with my website?', 'Do you offer monthly plans?', 'What industries do you work with?', 'How experienced is your team?', 'Do you have case studies?', 'What is the process?', 'Do you offer training?', 'Is there a contract?', 'How do you measure results?', 'Can I cancel anytime?', 'Do you have a blog?', 'What are the benefits?' );
		$unrelated = array( 'What is your favorite pizza?', 'Who won the football game yesterday?', 'Can you recommend a good novel?', 'What is the weather on Mars?', 'How tall is the Eiffel tower?' );
		return array( $questions, $unrelated );
	}

	/**
	 * Runs the live benchmark.
	 *
	 * @return array Result (stored in AICXA_Search_Index::OPTION_BENCHMARK['live']).
	 */
	public static function run_live() {
		list( $questions, $unrelated ) = self::live_questions();
		$out                           = array(
			'time'      => time(),
			'passages'  => AICXA_Search_Index::stats()['n'],
			'engines'   => array(),
			'questions' => count( $questions ) + count( $unrelated ),
		);
		foreach ( array( 'index', 'legacy' ) as $engine ) {
			if ( 'index' === $engine && ! AICXA_Search_Index::tables_installed() ) {
				continue;
			}
			$previous                  = AICXA_Search_Index::$force;
			AICXA_Search_Index::$force = $engine;
			$times                     = array();
			$memory                    = array();
			$answered_unrelated        = 0;
			$answered                  = 0;
			AICXA_Responder::answer( 'warm up' );
			foreach ( array_merge( $questions, $unrelated ) as $i => $question ) {
				if ( function_exists( 'memory_reset_peak_usage' ) ) {
					memory_reset_peak_usage();
				}
				$before   = memory_get_usage();
				$start    = microtime( true );
				$result   = AICXA_Responder::answer( $question );
				$times[]  = ( microtime( true ) - $start ) * 1000;
				$memory[] = max( 0, memory_get_peak_usage() - $before );
				$has      = ! empty( $result['answer'] ) && 'clarify' !== $result['status'];
				if ( $i >= count( $questions ) ) {
					$answered_unrelated += $has ? 1 : 0;
				} else {
					$answered += $has ? 1 : 0;
				}
			}
			AICXA_Search_Index::$force = $previous;
			$out['engines'][ $engine ] = array_merge(
				self::summary( $times, $memory ),
				array(
					'answered'           => $answered,
					'answered_unrelated' => $answered_unrelated,
				)
			);
		}
		$out['memory_peak_request'] = memory_get_peak_usage();
		$out['php']                 = PHP_VERSION;
		$all                        = get_option( AICXA_Search_Index::OPTION_BENCHMARK, array() );
		$all                        = is_array( $all ) ? $all : array();
		$all['live']                = $out;
		update_option( AICXA_Search_Index::OPTION_BENCHMARK, $all, false );
		return $out;
	}

	/**
	 * Latency and memory summary.
	 *
	 * @param float[] $times  Milliseconds.
	 * @param int[]   $memory Bytes.
	 * @return array{p50:float,p95:float,max:float,memory_p95:int,memory_max:int}
	 */
	public static function summary( array $times, array $memory ) {
		sort( $times );
		sort( $memory );
		$n = count( $times );
		return array(
			'p50'        => $n ? round( $times[ (int) floor( ( $n - 1 ) * 0.5 ) ], 1 ) : 0.0,
			'p95'        => $n ? round( $times[ (int) floor( ( $n - 1 ) * 0.95 ) ], 1 ) : 0.0,
			'max'        => $n ? round( end( $times ), 1 ) : 0.0,
			'memory_p95' => $memory ? (int) $memory[ (int) floor( ( count( $memory ) - 1 ) * 0.95 ) ] : 0,
			'memory_max' => $memory ? (int) end( $memory ) : 0,
		);
	}

	/**
	 * Synthetic data state.
	 *
	 * @return array{target:int,done:int,status:string,started:int}
	 */
	public static function state() {
		$state = get_option( self::OPTION_STATE, array() );
		return array_merge(
			array(
				'target'  => 0,
				'done'    => 0,
				'status'  => AICXA_Search_Index::bench_exists() ? 'complete' : 'none',
				'started' => 0,
			),
			is_array( $state ) ? $state : array()
		);
	}

	/**
	 * Starts creating synthetic data (tables created empty).
	 *
	 * @param int $passages Target number of passages (one of SIZES).
	 * @return bool
	 */
	public static function start( $passages ) {
		if ( ! in_array( (int) $passages, self::SIZES, true ) || ! AICXA_Search_Index::create_benchmark_tables() ) {
			return false;
		}
		update_option(
			self::OPTION_STATE,
			array(
				'target'  => (int) $passages,
				'done'    => 0,
				'status'  => 'building',
				'started' => time(),
			),
			false
		);
		return true;
	}

	/**
	 * Generates and indexes a batch of synthetic pages (about 4 passages each).
	 *
	 * @param float $seconds Time budget.
	 * @return array State.
	 */
	public static function generate_batch( $seconds = 10.0 ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand, WordPress.WP.AlternativeFunctions.rand_mt_rand -- deterministic synthetic text (same data for the same size), not security related.
		global $wpdb;
		$state = self::state();
		if ( 'building' !== $state['status'] ) {
			return $state;
		}
		$start = microtime( true );
		$words = explode( ' ', self::WORDS );
		$nw    = count( $words );
		$k     = $wpdb->prefix . 'aicxa_bench_knowledge';
		$c     = $wpdb->prefix . 'aicxa_bench_knowledge_chunks';
		$now   = current_time( 'mysql', true );
		while ( $state['done'] < $state['target'] && microtime( true ) - $start < $seconds ) {
			$page = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$k}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			mt_srand( 1000 + $page );
			$topic = self::TOPICS[ $page % count( self::TOPICS ) ];
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$k,
				array(
					'post_id'           => 0,
					'source_type'       => 'post',
					'post_type'         => 'page',
					'title'             => '[Synthetic benchmark] ' . ucwords( $topic ) . ' ' . ( intdiv( $page, count( self::TOPICS ) ) + 1 ),
					'source_url'        => home_url( '/synthetic-benchmark/' . ( $page + 1 ) . '/' ),
					'extracted_content' => '',
					'indexing_status'   => 'indexed',
					'source_status'     => 'publish',
					'sku'               => 'aicxa-synthetic',
					'last_indexed'      => $now,
					'created_at'        => $now,
					'updated_at'        => $now,
				)
			);
			$kid = (int) $wpdb->insert_id;
			$n   = mt_rand( 3, 5 );
			for ( $i = 0; $i < $n; $i++ ) {
				$text   = '';
				$length = 0;
				while ( $length < 1000 ) {
					$len = mt_rand( 10, 20 );
					$out = array();
					for ( $w = 0; $w < $len; $w++ ) {
						$r     = mt_rand( 1, 1000 );
						$out[] = $r <= ( $i ? 20 : 50 ) ? $topic : ( $r <= ( $i ? 35 : 80 ) ? self::FACETS[ mt_rand( 0, 9 ) ] : $words[ (int) floor( $nw * pow( mt_rand( 0, 9999 ) / 10000, 2.2 ) ) ] );
					}
					$text  .= ucfirst( implode( ' ', $out ) ) . '. ';
					$length = strlen( $text );
				}
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$c,
					array(
						'knowledge_id' => $kid,
						'chunk_index'  => $i,
						'heading_path' => ucwords( $topic ) . ( $i ? ' › ' . ucfirst( self::FACETS[ mt_rand( 0, 9 ) ] ) : '' ),
						'content'      => trim( $text ),
						'char_count'   => strlen( $text ),
						'chunk_hash'   => hash( 'sha256', $text ),
						'chunk_source' => 'extracted',
						'created_at'   => $now,
					)
				);
			}
			AICXA_Search_Index::with_bench(
				function () use ( $kid ) {
					AICXA_Search_Index::sync_knowledge( $kid );
				}
			);
			$state['done'] += $n;
		}
		// phpcs:enable
		if ( $state['done'] >= $state['target'] ) {
			$state['status'] = 'complete';
		}
		update_option( self::OPTION_STATE, $state, false );
		return $state;
	}

	/**
	 * Runs the synthetic benchmark (retrieval only: candidates, BM25, evidence).
	 *
	 * @return array|null Result, or null without synthetic data.
	 */
	public static function run_synthetic() {
		$state = self::state();
		if ( 'complete' !== $state['status'] || ! AICXA_Search_Index::bench_exists() ) {
			return null;
		}
		$result            = AICXA_Search_Index::with_bench(
			function () {
				$times               = array();
				$memory              = array();
				$hits                = 0;
				$count               = 0;
				$false               = 0;
				list( , $unrelated ) = self::live_questions();
				$questions           = array();
				foreach ( array_slice( self::TOPICS, 0, 30 ) as $i => $topic ) {
					$questions[] = array( 'How much does ' . $topic . ' cost and what is the ' . self::FACETS[ $i % 10 ] . '?', $topic );
				}
				foreach ( $unrelated as $q ) {
					$questions[] = array( $q, '' );
				}
				AICXA_Retriever::search( AICXA_Query_Analyzer::analyze( 'warm up' ) );
				foreach ( $questions as $q ) {
					if ( function_exists( 'memory_reset_peak_usage' ) ) {
						memory_reset_peak_usage();
					}
					$before   = memory_get_usage();
					$start    = microtime( true );
					$result   = AICXA_Retriever::search( AICXA_Query_Analyzer::analyze( $q[0] ) );
					$times[]  = ( microtime( true ) - $start ) * 1000;
					$memory[] = max( 0, memory_get_peak_usage() - $before );
					$top      = $result['ranked'] ? $result['ranked'][0]['title'] : '';
					if ( '' === $q[1] ) {
						$false += in_array( $result['status'], array( 'answer', 'partial' ), true ) ? 1 : 0;
						continue;
					}
					++$count;
					$hits += false !== stripos( $top, $q[1] ) ? 1 : 0;
				}
				return array_merge(
					self::summary( $times, $memory ),
					array(
						'precision_at_1'     => $count ? round( $hits / $count, 3 ) : 0,
						'answered_unrelated' => $false,
						'passages'           => AICXA_Search_Index::stats()['n'],
					)
				);
			}
		);
		$result['time']    = time();
		$result['storage'] = self::bench_storage();
		$all               = get_option( AICXA_Search_Index::OPTION_BENCHMARK, array() );
		$all               = is_array( $all ) ? $all : array();
		$all['synthetic']  = $result;
		update_option( AICXA_Search_Index::OPTION_BENCHMARK, $all, false );
		return $result;
	}

	/**
	 * Size of the synthetic tables (data + indexes, bytes).
	 *
	 * @return int
	 */
	public static function bench_storage() {
		global $wpdb;
		$wpdb->query( "ANALYZE TABLE {$wpdb->prefix}aicxa_bench_search_index, {$wpdb->prefix}aicxa_bench_search_terms, {$wpdb->prefix}aicxa_bench_knowledge_chunks" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(data_length + index_length),0) FROM information_schema.TABLES WHERE table_schema = DATABASE() AND table_name LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'aicxa_bench_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Removes the synthetic data (drops only the aicxa_bench_* tables).
	 *
	 * @return bool Whether they are gone.
	 */
	public static function remove() {
		$ok  = AICXA_Search_Index::drop_benchmark_tables();
		$all = get_option( AICXA_Search_Index::OPTION_BENCHMARK, array() );
		if ( is_array( $all ) ) {
			unset( $all['synthetic'] );
			update_option( AICXA_Search_Index::OPTION_BENCHMARK, $all, false );
		}
		return $ok;
	}
}
