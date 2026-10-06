<?php
/**
 * 1.5.0 — les chiffres mesurés sont DEMANDÉS, plus lus.
 *
 * Ce module chargeait un fichier de twizasolidarity (PublicFiguresService)
 * pour afficher les chiffres de l'accueil, de « Nos univers » et des
 * territoires. Il pose maintenant la question par le hook
 * actionTwizaPublicFigures, que twizasolidarity 1.75.0 écoute. Ce script
 * crée le hook. Idempotent ; aucune donnée ne bouge.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_5_0($module)
{
    return $module->installFiguresHook();
}
