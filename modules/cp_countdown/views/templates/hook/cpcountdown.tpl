{if $enddate!=null && $enddate >0 }
   <div class="countdown show" data-Date="{$enddate}">
        <div class="running is-couwntdown">
            <timer class="countdown-row countdown-show4">
			<span class="countdown-section">
				<span class="countdown-amount days"></span>
				<span class="countdown-period">{l s='Days' mod='cp_countdown'}</span>
			</span>

			<span class="countdown-section">
				<span class="countdown-amount hours"></span>
				<span class="countdown-period">{l s='Hrs' mod='cp_countdown'}</span>
			</span>
				
			<span class="countdown-section">
				<span class="countdown-amount minutes"></span>
				<span class="countdown-period">{l s='Mins' mod='cp_countdown'}</span>
			</span>
				
			<span class="countdown-section">
				<span class="countdown-amount seconds"></span>
				<span class="countdown-period">{l s='Secs' mod='cp_countdown'}</span>
			</span>
			</timer>
        </div>
    </div>
{/if}