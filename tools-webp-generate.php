<?php
/**
 * Pre-generate the WebP variant of every product and category thumbnail.
 *
 * PrestaShop 8.2 generates them lazily, at render time, inside ImageRetriever::
 * checkOrGenerateImageType() — so the site works without this script; it is the
 * FIRST visitor of each page who pays for it. This does the same work up front,
 * idempotently: a variant that already exists is skipped, so the script can be
 * killed and restarted, and it can be re-run after adding products.
 *
 * It writes {id}-{type}.webp beside the existing {id}-{type}.jpg. Nothing is
 * deleted and nothing is overwritten: the .jpg files stay exactly as they are,
 * as the fallback that <picture> falls back TO.
 *
 *   php tools-webp-generate.php [products|categories|all] [limit]
 */
$_SERVER['HTTP_HOST'] = 'twiza.pro';
require_once __DIR__ . '/config/config.inc.php';

$what = $argv[1] ?? 'all';
$limit = isset($argv[2]) ? (int) $argv[2] : 0;

$types = ImageType::getImagesTypes();
$made = 0; $skipped = 0; $failed = 0; $t0 = microtime(true);

function say($m) { echo date('H:i:s') . '  ' . $m . "\n"; flush(); }

/** One thumbnail. Returns 'made' | 'skip' | 'fail'. */
function variant($source, $dest, $w, $h)
{
    if (file_exists($dest)) {
        return 'skip';
    }
    if (!file_exists($source)) {
        return 'fail';
    }
    // forceType = true: ignore PS_IMAGE_QUALITY, we asked for webp and mean it.
    return ImageManager::resize($source, $dest, (int) $w, (int) $h, 'webp', true) ? 'made' : 'fail';
}

if ($what === 'products' || $what === 'all') {
    $rows = Db::getInstance()->executeS('SELECT id_image, id_product FROM ' . _DB_PREFIX_ . 'image ORDER BY id_image');
    say('products: ' . count($rows) . ' images');
    $n = 0;
    foreach ($rows as $r) {
        $id = (int) $r['id_image'];
        $dir = _PS_PROD_IMG_DIR_ . Image::getImgFolderStatic($id);
        $src = $dir . $id . '.jpg';
        foreach ($types as $t) {
            if (!$t['products']) {
                continue;
            }
            $res = variant($src, $dir . $id . '-' . $t['name'] . '.webp', $t['width'], $t['height']);
            $res === 'made' ? $made++ : ($res === 'skip' ? $skipped++ : $failed++);
        }
        if (++$n % 200 === 0) {
            say("  $n/" . count($rows) . " products · made $made · skipped $skipped · failed $failed · " . round(microtime(true) - $t0) . 's');
        }
        if ($limit && $n >= $limit) {
            break;
        }
    }
}

if ($what === 'categories' || $what === 'all') {
    $rows = Db::getInstance()->executeS('SELECT id_category FROM ' . _DB_PREFIX_ . 'category ORDER BY id_category');
    say('categories: ' . count($rows));
    foreach ($rows as $r) {
        $id = (int) $r['id_category'];
        foreach ($types as $t) {
            if (!$t['categories']) {
                continue;
            }
            // The small category type is cut from {id}_thumb.jpg, every other one from {id}.jpg.
            $src = _PS_CAT_IMG_DIR_ . $id . ($t['name'] === ImageType::getFormattedName('small') ? '_thumb' : '') . '.jpg';
            $res = variant($src, _PS_CAT_IMG_DIR_ . $id . '-' . $t['name'] . '.webp', $t['width'], $t['height']);
            $res === 'made' ? $made++ : ($res === 'skip' ? $skipped++ : $failed++);
        }
    }
}

say("DONE · made $made · skipped $skipped · failed $failed · " . round(microtime(true) - $t0) . 's');
