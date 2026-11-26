# CW Knowledge Base and AI Assistant

A single WordPress plugin that combines four related modules into one knowledge
base and AI assistant:

WordPress.org category: Knowledge Base / AI Chatbots.
| Module | Folder | What it does |
| --- | --- | --- |
| OpenRouter | `includes/openrouter/` | Encrypted OpenRouter key store and model settings |
| BIO Questions | `includes/bio-questions/` | CSV memory-jogger questions and draft posts |
| RAG | `includes/rag/` | Markdown knowledge-base generator and admin screen |
| Chat | `includes/chat/` | AI chat, feedback, transcripts and the 2nd Brain fallback |

The plugin keeps each module's original folder layout, constants and class
names. Only the packaging, activation hooks, text domain and uninstall routine
are unified.

## Requirements

- WordPress 6.0 or later
- PHP 8.0 or later
- An OpenRouter API key for the Chat module

## Installation

1. Copy the `cw-knowledge-base-and-ai-assistant` folder to `wp-content/plugins/`.
2. Activate **CW Knowledge Base and AI Assistant** in **Plugins**.
3. Open **OpenRouter** in wp-admin and save an API key and model.
4. Open **RAG** and run **Rebuild knowledge**.

## Folder layout

```
cw-knowledge-base-and-ai-assistant/
├── cw-knowledge-base-and-ai-assistant.php          Main plugin file: header, constants, module loader, activation hooks
├── uninstall.php              Merged uninstall routine
├── readme.txt                 WordPress.org readme
├── README.md                  This file
├── LICENSE                    GPL-2.0-or-later notice
├── index.php                  Silence is golden
├── languages/                 Translation files for the `cw-knowledge-base-and-ai-assistant` text domain
└── includes/
    ├── openrouter/            Original 06 OpenRouter plugin
    ├── bio-questions/         Original 100 BIO Questions plugin
    ├── rag/                   Original 25 RAG plugin
    └── chat/                  Original 20 Chat plugin
```

Each module still has its own `index.php` silence files and its own internal
`admin/`, `includes/`, `assets/`, `templates/` and `tools/` folders.

## Text domain

The whole plugin uses the single text domain `cw-knowledge-base-and-ai-assistant`.

The original modules used `wp2b-openrouter`, `wp2b-chat` and `wp2b-rag`. Those
strings were rewritten to `cw-knowledge-base-and-ai-assistant` in the unified copy. The admin page slugs
(`openrouter`, `wp2b-chat`, `wp2b-rag`, `bio-questions`) and the option prefixes
are unchanged, so existing URLs and settings keep working.

## Admin screens

The unified plugin keeps the four original top-level menus:

| Menu | Slug | Capability |
| --- | --- | --- |
| OpenRouter | `wp2b-openrouter` | `manage_options` |
| Chat | `wp2b-chat` | `manage_options` |
| Feedback | `wp2b-chat-feedback` | `manage_options` |
| Report | `wp2b-chat-report` | `manage_options` |
| RAG | `wp2b-rag` | `manage_options` |
| QUESTIONS | `bio-questions` | `manage_options` |

The Chat menu also registers **Feedback** and **Report** as submenus.

## Constants

Defined in `cw-knowledge-base-and-ai-assistant.php`:

| Constant | Value |
| --- | --- |
| `WP2B_SECOND_BRAIN_VERSION` | `1.0.1` |
| `WP2B_SECOND_BRAIN_FILE` | main plugin file |
| `WP2B_SECOND_BRAIN_DIR` | plugin directory |
| `WP2B_SECOND_BRAIN_URL` | plugin URL |
| `WP2B_SECOND_BRAIN_SLUG` | `cw-knowledge-base-and-ai-assistant` |

Each module keeps its own constants:

| Module | Constants |
| --- | --- |
| OpenRouter | `WP2BOR_*` |
| BIO Questions | `BIO_QUESTIONS_*` |
| RAG | `WP2BRAG_*` |
| Chat | `WP2BCHAT_*` |

`WP2BRAG_DOCS_FOLDER` and `WP2BCHAT_DOCS_FOLDER` must both be `rag`. Change both
together if you rename the uploads folder.

## Database tables

| Table | Module | Notes |
| --- | --- | --- |
| `{prefix}wp2bor_secrets` | OpenRouter | Encrypted API key and model |
| `{prefix}bio_questions` | BIO Questions | Imported question rows |
| `{prefix}wp2bchat_feedback` | Chat | Ratings, notes and `UPDATE:` corrections |

The tables are created on demand. The plugin uses `dbDelta` and the WordPress
options API.

## Uploads folders

| Folder | Module | Contents |
| --- | --- | --- |
| `uploads/questions/` | BIO Questions | CSV question files |
| `uploads/rag/` | RAG + Chat | Markdown knowledge base, search index, transcripts |
| `uploads/2ndbrain/` | Chat | Optional fallback wiki |

The plugin never deletes hand-added Markdown files. It only removes its own
generated `topic-`, `cat-` and `tag-` files when the source post or term is gone.

## Public integration API

The OpenRouter module exposes:

```php
$api_key = wp2bor_get_api_key();   // decrypted key, '' when not set
$model   = wp2bor_get_model();     // stored model or default
$config  = wp2bor_get_settings();  // api_key, model, configured, updated_at

if ( wp2bor_is_configured() ) {
    // call OpenRouter
}
```

## Filters

| Filter | Module | Purpose |
| --- | --- | --- |
| `wp2bor_menu_parent` | OpenRouter | Move the menu under another parent |
| `wp2brag_post_statuses` | RAG | Post statuses included in the catalog |
| `wp2brag_max_posts` | RAG | Maximum posts processed per run |
| `wp2brag_docs_folder` | RAG | Override the uploads folder name |
| `wp2bchat_htmx_url` | Chat | Override the bundled HTMX URL |
| `wp2bchat_docs_folder` | Chat | Override the uploads folder name |
| `wp2bchat_max_upload` | Chat | Maximum transcript size |
| `wp2brag_max_upload` | RAG | Maximum Markdown upload size |

## Activation and deactivation

`cw-knowledge-base-and-ai-assistant.php` registers all module activation callbacks against the main
plugin file:

```php
register_activation_hook( __FILE__, 'wp2bor_activate' );
register_activation_hook( __FILE__, 'bio_questions_activate' );
register_activation_hook( __FILE__, 'wp2brag_activate' );
register_activation_hook( __FILE__, 'wp2bchat_activate' );

register_deactivation_hook( __FILE__, 'wp2bor_deactivate' );
register_deactivation_hook( __FILE__, 'bio_questions_deactivate' );
```

The module files no longer register their own activation hooks. If you copy a
module out into a standalone plugin, add its activation hook back.

## Uninstall

`uninstall.php` merges the four original uninstall routines:

- OpenRouter credentials are dropped only when `WP2BOR_REMOVE_DATA_ON_UNINSTALL`
  is defined and true.
- The BIO questions table is dropped only when the "Delete the questions table
  when the plugin is uninstalled" option is enabled.
- The generated chat page and plugin options are removed.
- The feedback table and the Markdown catalog are kept.

## Building a distributable zip

From the repository root:

```bash
python skills/make-distributable/scripts/make-distributable.py cw-knowledge-base-and-ai-assistant --zip
```

The script checks the plugin header, `readme.txt`, version consistency and
folder structure, then writes `cw-knowledge-base-and-ai-assistant.zip` with a single top-level
folder.

## Documentation

- `docs/WORKFLOW.md` — the user-facing workflow for the knowledge base: `UPDATE:` corrections, memory-jogger questions, ratings, chat transcript uploads and the RAG screen actions.
- `docs/WORKFLOW.html` — the same workflow as a styled, navigable page.

## Development notes

- No Composer dependencies. The plugin uses only WordPress core and PHP.
- The RAG generator is deterministic. It does not call an AI service.
- The Chat module calls OpenRouter. The HTMX library is bundled at
  `includes/chat/assets/js/htmx.min.js`; change it with the `wp2bchat_htmx_url`
  filter if needed.
- The plugin refuses to overwrite its generated files. Uploads are restricted to
  the WordPress uploads folder.

## License

GPL-2.0-or-later. See `LICENSE`.
