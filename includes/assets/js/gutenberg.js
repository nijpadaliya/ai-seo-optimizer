/**
 * AI SEO Optimizer – Gutenberg Sidebar Panel
 *
 * Adds a collapsible sidebar panel to the block editor that shows:
 *  - Real-time SEO score (re-analyzed on every save)
 *  - Issues and suggestions
 *  - One-click AI suggestion buttons
 *
 * Uses WordPress block editor packages only (no external libs).
 */
( function () {
	'use strict';

	const { registerPlugin }              = wp.plugins;
	const { PluginSidebar, PluginSidebarMoreMenuItem } = wp.editPost;
	const { createElement: h, useState, useEffect, Fragment } = wp.element;
	const { PanelBody, PanelRow, Button, TextControl, Spinner, Notice, Icon } = wp.components;
	const { useSelect }                   = wp.data;
	const apiFetch                        = wp.apiFetch;
	const { __ }                          = wp.i18n;
	const cfg                             = window.aiSeoGutenberg || {};

	const SIDEBAR_NAME = 'ai-seo-sidebar';

	// ─── Score Badge ─────────────────────────────────────────────────────────

	function ScoreBadge( { score, grade } ) {
		const color = score >= 75 ? '#46b450' : score >= 50 ? '#ffb900' : '#dc3232';
		return h( 'div', {
			style: {
				display: 'flex', alignItems: 'center', gap: '12px',
				padding: '12px', background: '#f6f7f7', borderRadius: '6px',
				marginBottom: '12px',
			}
		},
			h( 'div', {
				style: {
					width: 56, height: 56, borderRadius: '50%',
					background: color, color: '#fff',
					display: 'flex', flexDirection: 'column',
					alignItems: 'center', justifyContent: 'center',
					fontWeight: 700, fontSize: 18, lineHeight: 1,
				}
			}, score, h( 'span', { style: { fontSize: 11, fontWeight: 400 } }, grade ) ),
			h( 'div', null,
				h( 'strong', null, __( 'SEO Score', 'ai-seo-optimizer' ) ),
				h( 'br' ),
				h( 'span', { style: { color: '#757575', fontSize: 12 } },
					score >= 75 ? __( 'Great job!', 'ai-seo-optimizer' )
					: score >= 50 ? __( 'Needs improvement', 'ai-seo-optimizer' )
					: __( 'Needs attention', 'ai-seo-optimizer' )
				)
			)
		);
	}

	// ─── Issues List ─────────────────────────────────────────────────────────

	function IssueList( { items, type } ) {
		if ( ! items || items.length === 0 ) {
			return h( 'p', { style: { color: '#46b450', fontSize: 13 } },
				type === 'issues' ? '✅ ' + __( 'No issues!', 'ai-seo-optimizer' ) : ''
			);
		}
		return h( 'ul', { style: { margin: 0, paddingLeft: 18, fontSize: 12 } },
			items.map( ( item, i ) =>
				h( 'li', { key: i, style: { marginBottom: 4, color: type === 'issues' ? '#dc3232' : '#555' } }, item )
			)
		);
	}

	// ─── AI Button ───────────────────────────────────────────────────────────

	function AIButton( { postId, keyword, type, label, remaining } ) {
		const [ loading, setLoading ] = useState( false );
		const [ result,  setResult  ] = useState( null );
		const [ error,   setError   ] = useState( null );

		const fetch = async () => {
			setLoading( true );
			setResult( null );
			setError( null );
			try {
				const data = await apiFetch( {
					url: cfg.restUrl + 'ai-suggest',
					method: 'POST',
					headers: { 'X-WP-Nonce': cfg.nonce },
					data: { post_id: postId, primary_keyword: keyword, type },
				} );
				setResult( data.result );
			} catch ( err ) {
				setError( err.message || 'Request failed.' );
			} finally {
				setLoading( false );
			}
		};

		return h( 'div', { style: { marginBottom: 12 } },
			h( Button, {
				variant: 'secondary',
				onClick: fetch,
				disabled: loading || remaining <= 0,
				isBusy: loading,
				style: { width: '100%', justifyContent: 'center', marginBottom: 4 },
			}, label ),
			error && h( 'p', { style: { color: '#dc3232', fontSize: 11, margin: 0 } }, error ),
			result && h( 'div', {
				style: {
					background: '#f0f6fc', border: '1px solid #c3d9ff',
					borderRadius: 4, padding: 8, fontSize: 12,
					whiteSpace: 'pre-wrap', marginTop: 4,
				}
			}, result )
		);
	}

	// ─── Main Sidebar Component ──────────────────────────────────────────────

	function AISEOSidebar() {
		const postId = useSelect( select => select( 'core/editor' ).getCurrentPostId() );
		const postContent = useSelect( select => select( 'core/editor' ).getEditedPostContent() );
		const isSaving = useSelect( select => select( 'core/editor' ).isSavingPost() );

		const [ keyword,   setKeyword   ] = useState( '' );
		const [ data,      setData      ] = useState( null );
		const [ loading,   setLoading   ] = useState( false );
		const [ error,     setError     ] = useState( null );
		const [ remaining, setRemaining ] = useState( 3 );

		// Re-analyze after each save.
		useEffect( () => {
			if ( ! isSaving && postId ) {
				runAnalysis();
			}
			// eslint-disable-next-line react-hooks/exhaustive-deps
		}, [ isSaving ] );

		const runAnalysis = async () => {
			if ( ! postId ) return;
			setLoading( true );
			setError( null );
			try {
				const result = await apiFetch( {
					url: cfg.restUrl + 'analyze',
					method: 'POST',
					headers: { 'X-WP-Nonce': cfg.nonce },
					data: { post_id: postId, primary_keyword: keyword },
				} );
				setData( result );
			} catch ( err ) {
				setError( err.message || 'Analysis failed.' );
			} finally {
				setLoading( false );
			}
		};

		return h( Fragment, null,

			// Menu item to open sidebar
			h( PluginSidebarMoreMenuItem, { target: SIDEBAR_NAME }, __( 'AI SEO Optimizer', 'ai-seo-optimizer' ) ),

			h( PluginSidebar, {
				name: SIDEBAR_NAME,
				title: __( 'AI SEO Optimizer', 'ai-seo-optimizer' ),
				icon: 'chart-line',
			},

				// ── Keyword input ────────────────────────────────────────────
				h( PanelBody, { title: __( 'Primary Keyword', 'ai-seo-optimizer' ), initialOpen: true },
					h( PanelRow, null,
						h( TextControl, {
							label: __( 'Focus Keyword', 'ai-seo-optimizer' ),
							value: keyword,
							onChange: setKeyword,
							placeholder: 'e.g. WordPress SEO',
						} )
					),
					h( PanelRow, null,
						h( Button, {
							variant: 'primary',
							onClick: runAnalysis,
							disabled: loading,
							isBusy: loading,
							style: { width: '100%', justifyContent: 'center' },
						}, loading ? __( 'Analyzing…', 'ai-seo-optimizer' ) : __( '🔍 Analyze Now', 'ai-seo-optimizer' ) )
					)
				),

				// ── Score ───────────────────────────────────────────────────
				data && h( PanelBody, { title: __( 'SEO Score', 'ai-seo-optimizer' ), initialOpen: true },
					h( PanelRow, null,
						h( ScoreBadge, { score: data.score.total, grade: data.score.grade } )
					),
					h( PanelRow, null,
						h( 'div', { style: { fontSize: 12, color: '#555' } },
							h( 'span', null, `📝 Words: ${ data.analysis.word_count }  ` ),
							h( 'span', null, `🔑 Density: ${ data.analysis.keyword_density }%` )
						)
					)
				),

				// ── Issues ───────────────────────────────────────────────────
				data && h( PanelBody, { title: `⚠️ ${ __( 'Issues', 'ai-seo-optimizer' ) } (${ data.analysis.issues.length })`, initialOpen: true },
					h( PanelRow, null,
						h( IssueList, { items: data.analysis.issues, type: 'issues' } )
					)
				),

				// ── Suggestions ──────────────────────────────────────────────
				data && data.analysis.suggestions.length > 0 && h( PanelBody, { title: `💡 ${ __( 'Suggestions', 'ai-seo-optimizer' ) }`, initialOpen: false },
					h( PanelRow, null,
						h( IssueList, { items: data.analysis.suggestions, type: 'suggestions' } )
					)
				),

				// ── AI Suggestions ───────────────────────────────────────────
				data && h( PanelBody, { title: `✨ ${ __( 'AI Suggestions', 'ai-seo-optimizer' ) }`, initialOpen: false },
					h( PanelRow, null,
						h( 'p', { style: { fontSize: 11, color: '#757575', margin: '0 0 8px' } },
							`${ remaining } AI requests remaining today`
						)
					),
					h( PanelRow, null,
						h( 'div', { style: { width: '100%' } },
							h( AIButton, {
								postId: data.post_id,
								keyword: data.primary_keyword,
								type: 'meta_description',
								label: '📝 ' + __( 'Generate Meta Description', 'ai-seo-optimizer' ),
								remaining,
							} ),
							h( AIButton, {
								postId: data.post_id,
								keyword: data.primary_keyword,
								type: 'headings',
								label: '📋 ' + __( 'Suggest Headings', 'ai-seo-optimizer' ),
								remaining,
							} ),
							h( AIButton, {
								postId: data.post_id,
								keyword: data.primary_keyword,
								type: 'content_improvements',
								label: '🚀 ' + __( 'Content Tips', 'ai-seo-optimizer' ),
								remaining,
							} )
						)
					)
				),

				// ── Error ────────────────────────────────────────────────────
				error && h( PanelBody, { opened: true },
					h( Notice, { status: 'error', isDismissible: false }, error )
				)
			)
		);
	}

	// ─── Register Plugin ─────────────────────────────────────────────────────
	registerPlugin( 'ai-seo-optimizer', {
		render: AISEOSidebar,
		icon:   'chart-line',
	} );
} )();
