{**
 * TWIZA Clair — `?v=<mtime>` for the theme's OWN asset files.
 *
 * Prints nothing but the query string, for one URI passed as `uri`, and only
 * when that URI is a file of this theme (/themes/twiza/…) that exists on disk.
 * Every other asset — classic's, the modules' — is printed exactly as before.
 *
 * WHY: the Hostinger CDN in front of twiza.pro keeps a separate compressed copy
 * of every static file PER Accept-Encoding, and it serves that copy well past
 * the `max-age=60` that assets/.htaccess sends. Measured 2026-10-02: Chromium's
 * « gzip, deflate, br, zstd » variant of twiza.4.css answered HIT with age 447
 * and the stylesheet of 01:35, eleven hours and three edits stale, while curl's
 * « br » variant was current. The filename digit (twiza.4) only helps when
 * somebody remembers to bump it; the file's own mtime changes exactly when the
 * file does. twizasolidarity::assetUri() stamps the module's files the same way.
 *}
{strip}
{if !empty($uri) && strpos($uri, '?') === false}
  {assign var=twStampPath value=$uri|regex_replace:'#^(https?:)?//[^/]+#':''}
  {if strpos($twStampPath, '/themes/twiza/') === 0}
    {assign var=twStampFile value="`$smarty.const._PS_ROOT_DIR_``$twStampPath`"}
    {if is_file($twStampFile)}?v={filemtime($twStampFile)}{/if}
  {/if}
{/if}
{/strip}
