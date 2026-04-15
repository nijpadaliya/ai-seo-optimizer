/**
 * AI SEO Optimizer – Admin Dashboard React App
 *
 * Vanilla React (via wp-element) app that provides:
 *  - Post selector
 *  - Real-time SEO score display with grade
 *  - Issues & suggestions list
 *  - AI suggestion panel (meta description / headings / content tips)
 *  - Internal link suggestions table
 *
 * Dependencies: wp-element, wp-api-fetch (enqueued by dashboard.php)
 */
( function () {
	'use strict';

	const { createElement: h, useState, useEffect, useCallback, Fragment } = wp.element;
	const apiFetch = wp.apiFetch;
	const cfg = window.aiSeoConfig || {};

	// ─── Utility ──────────────────────────────────────────────────────────────

	/** Colour-coded class based on score value */
	function scoreClass( score ) {
		if ( score >= 75 ) return 'ai-seo-score--good';
		if ( score >= 50 ) return 'ai-seo-score--ok';
		return 'ai-seo-score--poor';
	}

	/** Simple spinner element */
	function Spinner() {
		return h( 'span', { className: 'ai-seo-spinner', 'aria-hidden': 'true' } );
	}

	/** Notice banner */
	function Notice( { type, children } ) {
		return h( 'div', { className: `ai-seo-notice ai-seo-notice--${ type }` }, children );
	}

	// ─── Score Ring ───────────────────────────────────────────────────────────

	function ScoreRing( { score, grade } ) {
		const radius = 42;
		const circ   = 2 * Math.PI * radius;
		const offset = circ - ( score / 100 ) * circ;

		return h(
			'div',
			{ className: `ai-seo-score-ring ${ scoreClass( score ) }` },
			h(
				'svg',
				{ viewBox: '0 0 100 100', xmlns: 'http://www.w3.org/2000/svg' },
				// Track
				h( 'circle', { cx: 50, cy: 50, r: radius, fill: 'none', strokeWidth: 8, className: 'ai-seo-score-ring__track' } ),
				// Progress
				h( 'circle', {
					cx: 50, cy: 50, r: radius,
					fill: 'none', strokeWidth: 8,
					strokeDasharray: circ,
					strokeDashoffset: offset,
					strokeLinecap: 'round',
					className: 'ai-seo-score-ring__progress',
					style: { transform: 'rotate(-90deg)', transformOrigin: '50% 50%' },
				} )
			),
			h( 'div', { className: 'ai-seo-score-ring__label' },
				h( 'span', { className: 'ai-seo-score-ring__number' }, score ),
				h( 'span', { className: 'ai-seo-score-ring__grade' }, grade )
			)
		);
	}

	// ─── Breakdown Table ─────────────────────────────────────────────────────

	function ScoreBreakdown( { breakdown } ) {
		return h(
			'table',
			{ className: 'ai-seo-breakdown widefat' },
			h( 'thead', null,
				h( 'tr', null,
					h( 'th', null, 'Category' ),
					h( 'th', null, 'Score' ),
					h( 'th', null, 'Max' ),
					h( 'th', null, 'Bar' )
				)
			),
			h( 'tbody', null,
				Object.values( breakdown ).map( ( item, i ) => {
					const pct = Math.round( ( item.score / item.max ) * 100 );
					return h( 'tr', { key: i },
						h( 'td', null, item.label ),
						h( 'td', null, item.score ),
						h( 'td', null, item.max ),
						h( 'td', null,
							h( 'div', { className: 'ai-seo-bar' },
								h( 'div', {
									className: `ai-seo-bar__fill ${ pct >= 70 ? 'ai-seo-bar__fill--good' : pct >= 40 ? 'ai-seo-bar__fill--ok' : 'ai-seo-bar__fill--poor' }`,
									style: { width: `${ pct }%` }
								} )
							)
						)
					);
				} )
			)
		);
	}

	// ─── Issues & Suggestions ────────────────────────────────────────────────

	function IssueList( { items, type } ) {
		if ( ! items || items.length === 0 ) {
			return h( 'p', { className: 'ai-seo-empty' }, type === 'issues' ? '✅ No issues found!' : 'No suggestions.' );
		}
		return h(
			'ul',
			{ className: `ai-seo-list ai-seo-list--${ type }` },
			items.map( ( item, i ) =>
				h( 'li', { key: i, className: 'ai-seo-list__item' },
					h( 'span', { className: `ai-seo-list__icon` }, type === 'issues' ? '⚠️' : '💡' ),
					item
				)
			)
		);
	}

	// ─── AI Suggestion Panel ─────────────────────────────────────────────────

	function AISuggestionPanel( { postId, keyword } ) {
		const [ loading, setLoading ] = useState( false );
		const [ type,    setType    ] = useState( 'meta_description' );
		const [ result,  setResult  ] = useState( null );
		const [ error,   setError   ] = useState( null );
		const [ remaining, setRemaining ] = useState( cfg.dailyLimit );

		if ( ! cfg.apiKeySet ) {
			return h( Notice, { type: 'warning' },
				'⚠️ ',
				h( 'a', { href: cfg.settingsUrl }, 'Add your OpenAI API key' ),
				' to enable AI suggestions.'
			);
		}

		const handleFetch = useCallback( async () => {
			setLoading( true );
			setError( null );
			setResult( null );
			try {
				const data = await apiFetch( {
					url: cfg.restUrl + 'ai-suggest',
					method: 'POST',
					headers: { 'X-WP-Nonce': cfg.nonce },
					data: { post_id: postId, primary_keyword: keyword, type },
				} );
				setResult( data.result );
				setRemaining( data.remaining );
			} catch ( err ) {
				setError( err.message || 'AI request failed.' );
			} finally {
				setLoading( false );
			}
		}, [ postId, keyword, type ] );

		return h( 'div', { className: 'ai-seo-ai-panel' },
			h( 'div', { className: 'ai-seo-ai-panel__controls' },
				h( 'select', {
					value: type,
					onChange: e => { setType( e.target.value ); setResult( null ); },
					className: 'ai-seo-select',
				},
					h( 'option', { value: 'meta_description' }, 'Generate Meta Description' ),
					h( 'option', { value: 'headings' },         'Suggest Headings' ),
					h( 'option', { value: 'content_improvements' }, 'Content Improvements' )
				),
				h( 'button', {
					className: 'button button-primary',
					onClick: handleFetch,
					disabled: loading || remaining === 0,
				}, loading ? h( Spinner ) : '✨ Generate' )
			),
			h( 'p', { className: 'ai-seo-ai-panel__quota' },
				`${ remaining } / ${ cfg.dailyLimit } AI requests remaining today`
			),
			error && h( Notice, { type: 'error' }, error ),
			result && h( 'div', { className: 'ai-seo-ai-panel__result' },
				h( 'pre', null, result )
			)
		);
	}

	// ─── Internal Links Panel ────────────────────────────────────────────────

	function InternalLinksPanel( { postId, keyword } ) {
		const [ links,   setLinks   ] = useState( null );
		const [ loading, setLoading ] = useState( false );
		const [ error,   setError   ] = useState( null );

		const fetchLinks = useCallback( async () => {
			setLoading( true );
			setError( null );
			try {
				const data = await apiFetch( {
					url: cfg.restUrl + 'internal-links',
					method: 'POST',
					headers: { 'X-WP-Nonce': cfg.nonce },
					data: { post_id: postId, primary_keyword: keyword },
				} );
				setLinks( data.suggestions );
			} catch ( err ) {
				setError( err.message || 'Failed to fetch link suggestions.' );
			} finally {
				setLoading( false );
			}
		}, [ postId, keyword ] );

		return h( 'div', { className: 'ai-seo-links-panel' },
			h( 'button', { className: 'button', onClick: fetchLinks, disabled: loading },
				loading ? h( Spinner ) : '🔗 Find Internal Links'
			),
			error && h( Notice, { type: 'error' }, error ),
			links && ( links.length === 0
				? h( 'p', { className: 'ai-seo-empty' }, 'No related posts found.' )
				: h( 'table', { className: 'widefat ai-seo-links-table' },
					h( 'thead', null, h( 'tr', null,
						h( 'th', null, 'Post' ),
						h( 'th', null, 'Score' ),
						h( 'th', null, 'Matching Keywords' )
					) ),
					h( 'tbody', null,
						links.map( l =>
							h( 'tr', { key: l.post_id },
								h( 'td', null, h( 'a', { href: l.url, target: '_blank', rel: 'noopener' }, l.title ) ),
								h( 'td', null, l.relevance_score ),
								h( 'td', null, l.matching_words.join( ', ' ) )
							)
						)
					)
				)
			)
		);
	}

	// ─── Post Selector ───────────────────────────────────────────────────────

	function PostSearch( { onSelect } ) {
		const [ query,   setQuery   ] = useState( '' );
		const [ results, setResults ] = useState( [] );
		const [ loading, setLoading ] = useState( false );

		const search = useCallback( async ( q ) => {
			if ( q.length < 2 ) { setResults( [] ); return; }
			setLoading( true );
			try {
				const posts = await apiFetch( {
					path: `/wp/v2/posts?search=${ encodeURIComponent( q ) }&per_page=10&_fields=id,title`,
					headers: { 'X-WP-Nonce': cfg.nonce },
				} );
				setResults( posts );
			} catch { setResults( [] ); }
			finally { setLoading( false ); }
		}, [] );

		useEffect( () => {
			const timer = setTimeout( () => search( query ), 300 );
			return () => clearTimeout( timer );
		}, [ query, search ] );

		return h( 'div', { className: 'ai-seo-post-search' },
			h( 'div', { className: 'ai-seo-post-search__input-wrap' },
				h( 'input', {
					type: 'search',
					placeholder: 'Search posts…',
					value: query,
					onChange: e => setQuery( e.target.value ),
					className: 'regular-text',
				} ),
				loading && h( Spinner )
			),
			results.length > 0 && h( 'ul', { className: 'ai-seo-post-search__results' },
				results.map( p =>
					h( 'li', { key: p.id },
						h( 'button', {
							className: 'button-link',
							onClick: () => { onSelect( p ); setResults( [] ); setQuery( p.title.rendered ); },
						}, p.title.rendered )
					)
				)
			)
		);
	}

	// ─── Main App ────────────────────────────────────────────────────────────

	function App() {
		const [ selectedPost, setSelectedPost ] = useState( null );
		const [ keyword,      setKeyword      ] = useState( '' );
		const [ data,         setData         ] = useState( null );
		const [ loading,      setLoading      ] = useState( false );
		const [ error,        setError        ] = useState( null );
		const [ activeTab,    setActiveTab    ] = useState( 'overview' );

		const runAnalysis = useCallback( async () => {
			if ( ! selectedPost ) return;
			setLoading( true );
			setError( null );
			try {
				const result = await apiFetch( {
					url: cfg.restUrl + 'analyze',
					method: 'POST',
					headers: { 'X-WP-Nonce': cfg.nonce },
					data: { post_id: selectedPost.id, primary_keyword: keyword },
				} );
				setData( result );
				setActiveTab( 'overview' );
			} catch ( err ) {
				setError( err.message || 'Analysis failed.' );
			} finally {
				setLoading( false );
			}
		}, [ selectedPost, keyword ] );

		const tabs = [
			{ id: 'overview',  label: '📊 Overview'  },
			{ id: 'ai',        label: '✨ AI Suggestions' },
			{ id: 'links',     label: '🔗 Internal Links' },
		];

		return h( 'div', { className: 'ai-seo-app' },

			// ── Controls bar ─────────────────────────────────────────────────
			h( 'div', { className: 'ai-seo-controls card' },
				h( 'div', { className: 'ai-seo-controls__row' },
					h( 'div', { className: 'ai-seo-controls__field' },
						h( 'label', null, 'Post' ),
						h( PostSearch, { onSelect: setSelectedPost } )
					),
					h( 'div', { className: 'ai-seo-controls__field' },
						h( 'label', null, 'Primary Keyword' ),
						h( 'input', {
							type: 'text',
							placeholder: 'e.g. WordPress SEO',
							value: keyword,
							onChange: e => setKeyword( e.target.value ),
							className: 'regular-text',
						} )
					),
					h( 'div', { className: 'ai-seo-controls__field ai-seo-controls__field--action' },
						h( 'button', {
							className: 'button button-primary button-large',
							onClick: runAnalysis,
							disabled: ! selectedPost || loading,
						}, loading ? h( Fragment, null, h( Spinner ), ' Analyzing…' ) : '🔍 Analyze' )
					)
				)
			),

			error && h( Notice, { type: 'error' }, error ),

			// ── Results ──────────────────────────────────────────────────────
			data && h( 'div', { className: 'ai-seo-results' },

				// Tab bar
				h( 'div', { className: 'ai-seo-tabs', role: 'tablist' },
					tabs.map( t =>
						h( 'button', {
							key: t.id,
							role: 'tab',
							'aria-selected': activeTab === t.id,
							className: `ai-seo-tab ${ activeTab === t.id ? 'ai-seo-tab--active' : '' }`,
							onClick: () => setActiveTab( t.id ),
						}, t.label )
					)
				),

				// Overview tab
				activeTab === 'overview' && h( 'div', { className: 'ai-seo-panel card' },
					h( 'div', { className: 'ai-seo-overview' },

						h( 'div', { className: 'ai-seo-overview__score' },
							h( ScoreRing, { score: data.score.total, grade: data.score.grade } ),
							h( 'div', { className: 'ai-seo-overview__meta' },
								h( 'p', null, `📝 Word count: ${ data.analysis.word_count }` ),
								h( 'p', null, `🔑 Keyword density: ${ data.analysis.keyword_density }%` ),
								h( 'p', null, `📖 Avg sentence: ${ data.analysis.avg_sentence_len } words` )
							)
						),

						h( 'h3', null, 'Score Breakdown' ),
						h( ScoreBreakdown, { breakdown: data.score.breakdown } ),

						h( 'h3', null, '⚠️ Issues' ),
						h( IssueList, { items: data.analysis.issues, type: 'issues' } ),

						h( 'h3', null, '💡 Suggestions' ),
						h( IssueList, { items: data.analysis.suggestions, type: 'suggestions' } )
					)
				),

				// AI suggestions tab
				activeTab === 'ai' && h( 'div', { className: 'ai-seo-panel card' },
					h( 'h3', null, '✨ AI-Powered Suggestions' ),
					h( AISuggestionPanel, { postId: data.post_id, keyword: data.primary_keyword } )
				),

				// Internal links tab
				activeTab === 'links' && h( 'div', { className: 'ai-seo-panel card' },
					h( 'h3', null, '🔗 Internal Link Suggestions' ),
					h( 'p', { className: 'description' }, 'These are existing posts that are relevant to the current content. Manually add them as links.' ),
					h( InternalLinksPanel, { postId: data.post_id, keyword: data.primary_keyword } )
				)
			),

			// ── Empty state ───────────────────────────────────────────────────
			! data && ! loading && h( 'div', { className: 'ai-seo-empty-state card' },
				h( 'div', { className: 'ai-seo-empty-state__icon' }, '🔍' ),
				h( 'h2', null, 'Select a post and click Analyze' ),
				h( 'p', null, 'AI SEO Optimizer will score your content and suggest improvements.' )
			)
		);
	}

	// ─── Mount ───────────────────────────────────────────────────────────────
	const root = document.getElementById( 'ai-seo-root' );
	if ( root ) {
		wp.element.render( h( App ), root );
	}
} )();
