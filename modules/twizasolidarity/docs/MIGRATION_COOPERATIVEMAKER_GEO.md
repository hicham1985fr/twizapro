# Géographie — suggestions à vérifier par un humain

Les 195 coopératives importées de `cooperativemaker` n'avaient **aucune donnée
géographique** : les 195 lignes portaient `id_territoire = 11`, une constante
jamais renseignée.

La géographie n'a donc **pas été inventée**. Chaque coopérative pointe vers la
région marqueur `NON-RENSEIGNEE` (inactive), et le diagnostic
`access_active_membership_ineligible_cooperative` sert de compteur de tâches.

Ce qui suit n'est **pas** une affectation : ce sont les seuls cas où le nom ou
la description mentionne un lieu reconnu dans le référentiel. **12 sur 195.**
Chacun doit être confirmé par une personne avant d'être appliqué — l'étape
locality de la politique d'équité s'appuie dessus.

| Coopérative | Code | Lieu détecté | Type |
|---|---|---|---|
| NISSAE IKNIOUEN | `CM-0012` | **Ikniouen** | ville |
| Coopérative De Filles D'azghar Ait Youss | `CM-0080` | **Azghar** | ville |
| Coopérative Artisanal Assalam | `CM-0082` | **Bouknadel** | ville |
| Coopérative Jile Tamegroute Artisanat | `CM-0127` | **Tamegroute** | ville |
| Coopérative Rif Bni Bchir | `CM-0128` | **Bni Bchir** | ville |
| COOPÉRATIVE SAVON TAZA | `CM-0146` | **Taza** | ville |
| COOPÉRATIVE NISSAE BASMAT TAMGROUT | `CM-0147` | **Zagora** | ville |
| AGADIR ALAALIYA | `CM-0159` | **Agadir** | ville |
| TAYRA SAFI | `CM-0169` | **Safi** | ville |
| TIFINAGH NADOR | `CM-0170` | **Nador** | ville |
| COOPÉRATIVE JOURY TETOUAN | `CM-0174` | **Tetouan** | ville |
| C00PERATIVE  ARTINA | `CM-0200` | **Chefchaouen** | ville |

**12 suggestions · 183 coopératives sans aucun indice.**

Pour les autres, l'information n'existe nulle part dans les données migrées.
Elle devra venir des coopératives elles-mêmes, au moment de leur approbation.
