{**
 * TWIZA Clair — ps_categorytree: rendered empty on purpose.
 *
 * Brief « TWIZA — Améliorations design de la Marketplace », point 3:
 *   « Supprimer le petit bloc "Marketplace / Art du Métal / Art du Textile"
 *     en haut à gauche, car ces catégories existent déjà dans les filtres
 *     et dans la zone Sous-catégories. »
 *
 * The block duplicated navigation that the faceted-search « Catégories » facet
 * and the horizontal sub-category cards already provide, and it pushed the
 * filter panel below the fold on laptop screens.
 *
 * Kept as an empty override rather than an unhook so the removal travels with
 * the theme and is one file deletion away from being undone. To bring the block
 * back: delete this file (BO ▸ Design ▸ Positions still lists the module on
 * displayLeftColumn).
 *}
