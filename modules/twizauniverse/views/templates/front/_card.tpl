{**
 * TWIZA Universe — a univers as a card: its photo, name and count.
 *}
<a class="tw-uv-card" href="{$card.url|escape:'html':'UTF-8'}">
  <span class="tw-uv-card__photo">{if $card.image}<img src="{$card.image|escape:'html':'UTF-8'}" alt="" loading="lazy">{/if}</span>
  <span class="tw-uv-card__name">{$card.name|escape:'html':'UTF-8'}</span>
  <span class="tw-uv-card__count">{l s='%count% creation(s)' d='Modules.Twizauniverse.Shop' sprintf=['%count%' => $card.count]}</span>
</a>
