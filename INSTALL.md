# AI SEO Optimizer Lite – Installation & Usage Guide

## Table of Contents
1. Requirements
2. Installation
3. Adding Your OpenAI API Key
4. Using the Admin Dashboard
5. Using the Gutenberg Sidebar
6. REST API Reference
7. Troubleshooting
8. Pro Features (Auto-Fix)

---

## 1. Requirements

| Requirement | Minimum |
|-------------|---------|
| WordPress   | 6.0+    |
| PHP         | 8.0+    |
| MySQL       | 5.7+ or MariaDB 10.3+ |
| Browser     | Any modern browser (Chrome, Firefox, Edge, Safari) |

---

## 2. Installation

### Method A — Manual Upload (recommended for production)

1. Download or clone this repository so you have an `ai-seo-optimizer/` folder.
2. Upload the entire folder to `/wp-content/plugins/` on your server.
3. Log in to your WordPress admin panel.
4. Go to **Plugins → Installed Plugins**.
5. Find **AI SEO Optimizer Lite** and click **Activate**.
6. On activation the plugin automatically creates the `wp_ai_seo_usage` database table.
7. You should now see **AI SEO** in the left admin menu.

### Method B — WP Admin Upload

1. Zip the `ai-seo-optimizer/` folder → `ai-seo-optimizer.zip`.
2. Go to **Plugins → Add New → Upload Plugin**.
3. Choose the zip file and click **Install Now**, then **Activate**.

### Verify Installation

After activation, navigate to **AI SEO → AI SEO** in the admin menu.
You should see the dashboard with a post-search input.

---

## 3. Adding Your OpenAI API Key

The plugin works without an API key (scoring and analysis run locally).
AI suggestions (meta descriptions, headings, content tips) require an OpenAI key.

### Step-by-Step

1. Go to [platform.openai.com](https://platform.openai.com) and sign in (or create a free account).
2. Click your profile picture → **View API Keys**.
3. Click **+ Create new secret key**, name it (e.g. "AI SEO Plugin"), and copy the key.
4. In your WordPress admin, go to **AI SEO → Settings**.
5. Paste the key into **OpenAI API Key** and click **Save Settings**.
6. The dashboard will now show AI suggestion buttons.

> **Note:** The free OpenAI tier includes enough credits for casual use.
> Each AI suggestion call uses one API request and is capped at **3 requests per user per day**.

---

## 4. Using the Admin Dashboard

Navigate to **AI SEO → AI SEO** in the left admin menu.

### Analyzing a Post

1. **Search for a post** using the search input (type 2+ characters to see results).
2. **Enter a Primary Keyword** (optional but strongly recommended — e.g. "WordPress SEO tips").
3. Click **🔍 Analyze**.
4. Results appear in three tabs:

### Tabs

#### 📊 Overview
- **Score Ring** — Your 0–100 SEO score with a letter grade (A–F).
- **Score Breakdown** — Points earned per category (keyword, headings, meta, length, readability).
- **Issues** — Problems that need fixing (e.g. "No H1 heading found").
- **Suggestions** — How to address each issue.

#### ✨ AI Suggestions
Requires OpenAI API key. Choose one of:
- **Generate Meta Description** — A 155-character, keyword-rich description.
- **Suggest Headings** — One H1 + three H2 alternatives.
- **Content Improvements** — Three actionable editorial tips based on your issues.

Daily quota (3/day) is shown. It resets at midnight (WordPress site time).

#### 🔗 Internal Links
Click **Find Internal Links** to get a list of your existing posts that are
topically relevant. Copy the URLs and manually add them to your content.

---

## 5. Using the Gutenberg Sidebar

When editing a post or page in the Gutenberg editor:

1. Click the **Plugins menu** (puzzle icon) in the top-right toolbar.
2. Select **AI SEO Optimizer** to open the sidebar.
3. Enter a **Focus Keyword** in the sidebar.
4. Click **🔍 Analyze Now** (or save the post — the plugin re-analyzes automatically after each save).
5. The sidebar shows your score, issues, and AI suggestion buttons in real time.

---

## 6. REST API Reference

All endpoints require authentication (logged-in user with `edit_posts` capability).
Include the REST nonce in the `X-WP-Nonce` header.

### Base URL
```
https://yoursite.com/wp-json/ai-seo/v1/
```

---

### POST /ai-seo/v1/analyze

Analyze a post and return its SEO score.

**Request body (JSON):**
```json
{
  "post_id": 42,
  "primary_keyword": "WordPress SEO"
}
```

**Success response (200):**
```json
{
  "post_id": 42,
  "primary_keyword": "WordPress SEO",
  "analysis": {
    "word_count": 847,
    "keyword_density": 1.18,
    "headings": {
      "h1": ["How to Master WordPress SEO in 2025"],
      "h2": ["On-Page Optimization", "Technical SEO", "Link Building"],
      "h3": [], "h4": [], "h5": [], "h6": []
    },
    "avg_sentence_len": 16.4,
    "issues": ["No meta description set."],
    "suggestions": ["Write a 50–160 character meta description including your keyword."]
  },
  "score": {
    "total": 73,
    "grade": "B",
    "breakdown": {
      "keyword":     { "score": 20, "max": 25, "label": "Keyword Usage" },
      "headings":    { "score": 20, "max": 20, "label": "Heading Structure" },
      "meta":        { "score": 8,  "max": 25, "label": "Meta Tags" },
      "content_len": { "score": 18, "max": 20, "label": "Content Length" },
      "readability": { "score": 7,  "max": 10, "label": "Readability" }
    }
  }
}
```

**cURL example:**
```bash
curl -X POST https://yoursite.com/wp-json/ai-seo/v1/analyze \
  -H "Content-Type: application/json" \
  -H "X-WP-Nonce: YOUR_NONCE" \
  -d '{"post_id": 42, "primary_keyword": "WordPress SEO"}'
```

---

### POST /ai-seo/v1/ai-suggest

Generate an AI suggestion. Requires OpenAI API key to be set.

**Request body (JSON):**
```json
{
  "post_id": 42,
  "primary_keyword": "WordPress SEO",
  "type": "meta_description"
}
```

**`type` options:**
- `meta_description` — Generate a 155-char meta description.
- `headings` — Suggest H1 + H2 alternatives.
- `content_improvements` — Three editorial improvement tips.

**Success response (200):**
```json
{
  "type": "meta_description",
  "result": "Master WordPress SEO with our step-by-step 2025 guide. Learn keyword research, on-page tips, and link building strategies.",
  "remaining": 2
}
```

**Error response (429 — rate limit hit):**
```json
{
  "success": false,
  "code": "ai_error",
  "message": "Daily AI limit reached (3 requests/day). Try again tomorrow."
}
```

**cURL example:**
```bash
curl -X POST https://yoursite.com/wp-json/ai-seo/v1/ai-suggest \
  -H "Content-Type: application/json" \
  -H "X-WP-Nonce: YOUR_NONCE" \
  -d '{"post_id": 42, "primary_keyword": "WordPress SEO", "type": "meta_description"}'
```

---

### POST /ai-seo/v1/internal-links

Find related posts to link from the current post.

**Request body (JSON):**
```json
{
  "post_id": 42,
  "primary_keyword": "WordPress SEO"
}
```

**Success response (200):**
```json
{
  "post_id": 42,
  "count": 3,
  "suggestions": [
    {
      "post_id": 17,
      "title": "10 SEO Mistakes to Avoid",
      "url": "https://yoursite.com/seo-mistakes/",
      "relevance_score": 24,
      "matching_words": ["wordpress", "optimize", "keyword", "search"]
    },
    {
      "post_id": 8,
      "title": "Beginner's Guide to On-Page SEO",
      "url": "https://yoursite.com/on-page-seo/",
      "relevance_score": 18,
      "matching_words": ["seo", "content", "headings"]
    }
  ]
}
```

**cURL example:**
```bash
curl -X POST https://yoursite.com/wp-json/ai-seo/v1/internal-links \
  -H "Content-Type: application/json" \
  -H "X-WP-Nonce: YOUR_NONCE" \
  -d '{"post_id": 42, "primary_keyword": "WordPress SEO"}'
```

### Getting the REST Nonce (for custom integrations)

```javascript
// In a WordPress script, use wp_localize_script to pass the nonce:
// wp_localize_script( 'my-script', 'myData', [ 'nonce' => wp_create_nonce( 'wp_rest' ) ] );

// Or fetch it dynamically (logged-in users only):
fetch('/wp-json/')
  .then(r => r.headers.get('X-WP-Nonce')); // Not always present; use localize_script instead.
```

---

## 7. Troubleshooting

### "Rest route not found" error
- Deactivate and reactivate the plugin to flush rewrite rules.
- Go to **Settings → Permalinks** and click **Save Changes**.
- Ensure pretty permalinks are enabled (not plain `?p=123`).

### AI suggestions return "API key not configured"
- Go to **AI SEO → Settings** and confirm the key is saved.
- Verify the key starts with `sk-` and has no extra spaces.
- Test your key at [platform.openai.com/playground](https://platform.openai.com/playground).

### DB table not created
- Check that your database user has `CREATE TABLE` privileges.
- Run `SELECT * FROM wp_ai_seo_usage;` in phpMyAdmin to confirm.
- Deactivate → reactivate the plugin to re-run the install routine.

### Score is always 0
- Make sure the post has been published or has content.
- The post must be of type `post` or `page`.

### Gutenberg sidebar not showing
- Confirm `wp-plugins` and `wp-edit-post` scripts are available (standard in WP 6.0+).
- Check the browser console for JavaScript errors.
- Ensure no other plugin is conflicting with `wp.element`.

---

## 8. Pro Features (Auto-Fix Engine)

The `AI_SEO_Auto_Fix` class is fully implemented but **gated** by the
`AI_SEO_PRO_AUTO_FIX` constant (defined as `false` in the free version).

**Available when Pro is enabled:**

| Feature | Method |
|---------|--------|
| Save AI meta description to post | `update_meta_description( $post_id, $description )` |
| Fill empty image alt texts | `add_image_alt_text( $post_id )` |
| Preview content with links injected | `prepare_internal_link_insertion( $content, $suggestions )` |

**To enable for development/testing** (not for production without a license system):
```php
// In wp-config.php:
define( 'AI_SEO_PRO_AUTO_FIX', true );
```

---

## File Structure

```
ai-seo-optimizer/
├── ai-seo-optimizer.php          Main plugin bootstrap
├── readme.txt                    WordPress plugin readme
├── INSTALL.md                    This file
└── includes/
    ├── class-analyzer.php        Content analysis engine
    ├── class-score.php           SEO scoring engine
    ├── class-ai-engine.php       OpenAI integration + rate limiting
    ├── class-internal-links.php  Internal link suggestions
    ├── class-auto-fix.php        Auto-fix engine (Pro-gated)
    ├── admin/
    │   └── dashboard.php         Admin page controller
    ├── api/
    │   └── class-routes.php      REST API endpoints
    ├── database/
    │   └── class-install.php     DB table creation & upgrades
    └── assets/
        ├── js/
        │   ├── app.js            Admin dashboard React app
        │   └── gutenberg.js      Block editor sidebar
        └── css/
            └── style.css         Admin styles
```
