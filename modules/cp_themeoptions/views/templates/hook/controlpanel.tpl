<div class="control-paneltool">
<div class="panel_content">
    <div class="panel-close hidepanel"></div>

    <h2 class="panel_headding">Theme Customizer</h2>
    
    <div class="panel-settings">
            <div class="control-group-wrapper color-group skin-setting">
                <div class="control_grouptitle">Default Skins</div>
                <div class="control-group">
                    <div class="control-grouplist">
                        <div class="color-items"> 
                            <div class="color-item" data-color="#63B095" style="background-color:#63B095"></div>                            
                            <div class="color-item" data-color="#61A194" style="background-color:#61A194"></div>
                            <div class="color-item" data-color="#6CA6BA" style="background-color:#6CA6BA"></div>
                            <div class="color-item" data-color="#D98F68" style="background-color:#D98F68"></div> 
                            <div class="color-item" data-color="#70AB6A" style="background-color:#70AB6A"></div>
                            <div class="color-item" data-color="#DEA092" style="background-color:#DEA092"></div> 
                            <div class="color-item" data-color="#D4B76C" style="background-color:#D4B76C"></div>                            
                            <div class="color-item" data-color="#CF6580" style="background-color:#CF6580"></div>
                        </div> 
                    </div>
                </div>
            </div>

            <div class="control-group-wrapper color-group color-setting">
                <div class="control_grouptitle">Color & Font Settings</div>
                <div class="control-group">

                <div class="control-grouplist">                    
                        <div class="control_label"><label for="primaryColor">Primary Color</label></div>
                        <div class="control-tool">
                            <input type="text" id="primaryColor" class="preview_color"> 
                        </div>
                    </div>

                    <div class="control-grouplist">                    
                        <div class="control_label"><label for="secondaryColor">Secondary Color</label></div>
                        <div class="control-tool">
                            <input type="text" id="secondaryColor" class="preview_color">
                        </div>                         
                    </div>

                    <div class="control-grouplist">                    
                        <div class="control_label"><label for="priceColor">Price Color</label></div>
                        <div class="control-tool">
                            <input type="text" id="priceColor" class="preview_color">
                        </div>                         
                    </div>

                    <div class="control-grouplist">                    
                        <div class="control_label"><label for="linkHoverColor">Link Hover Color</label></div>
                        <div class="control-tool">
                            <input type="text" id="linkHoverColor" class="preview_color">
                        </div>                         
                    </div>
                    <div class="control-grouplist">                    
                        <div class="control_label">Body Font Family</div>
                        <div class="control-tool">
                            <div class="preview_font">
                                <select name="bodyFont" id="bodyFont">
                                    {foreach from=$fontlist_array item=i}
                                        <option value="{$i.name}" data-link="//fonts.googleapis.com/css2?family={$i.link}">{$i.name}</option>
                                    {/foreach}
                                </select>
                            </div>
                        </div>                         
                    </div>

                     <div class="control-grouplist">                    
                        <div class="control_label">Body Font Size</div>
                        <div class="control-tool">
                            <div class="preview_font">
                                <select name="bodyFontSize" id="bodyFontSize">
                                    {foreach from=$fontsize_array item=i}
                                        <option value="{$i.name}">{$i.name}</option>
                                    {/foreach}
                                </select>
                            </div>
                        </div>                         
                    </div>

                    <div class="control-grouplist">                    
                        <div class="control_label">Title Font Family</div>
                        <div class="control-tool">
                            <div class="preview_font">
                                <select name="titleFont" id="titleFont">
                                    {foreach from=$fontlist_array item=i}
                                        <option value="{$i.name}" data-link="//fonts.googleapis.com/css2?family={$i.link}">{$i.name}</option>
                                    {/foreach}
                                </select>
                            </div>
                        </div>                         
                    </div>
                    
                    <div class="control-grouplist">                    
                        <div class="control_label">Title Font Size</div>
                        <div class="control-tool">
                            <div class="preview_font">
                                <select name="titleFontSize" id="titleFontSize">
                                    {foreach from=$fontsize_array item=i}
                                        <option value="{$i.name}">{$i.name}</option>
                                    {/foreach}
                                </select>
                            </div>
                        </div>                         
                    </div>
                </div>
            </div>

            

            <div class="control-group-wrapper layout-setting">
                <div class="control_grouptitle">Layout Settings</div>
                <div class="control-group">   
                    <div class="control-grouplist"> 
                        <div class="control_label">Boxed Layout</div>
                        <div class="control-tool">                        
                            <div class="switchOption layoutOption">
                                <input type="radio" id="layoutWide" name="switch_layout" value="widelayout">
                                <label for="layoutWide"><span></span></label>
                                <input type="radio" id="layoutBoxed" name="switch_layout" value="boxlayout">
                                <label for="layoutBoxed"><span></span></label>                                
                                <span class="slider"></span>
                            </div>                        
                        </div>
                    </div>
                    
                    <div class="control-grouplist" id="pattern_block" style="display:none"> 
                        <div class="control-grouplist">                    
                            <div class="control_label">Body Back Color</div>
                            <div class="control-tool">
                                <input type="text" id="bodyBkgColor" class="preview_color">
                            </div>
                        </div>
                        <div class="pattern-items">  
                            {for $i=1 to 10}
                                <div class="pattern-item" id="pattern{$i}" style="background-image:url({$image_url}/body-bg{$i}.png)" data-image-url="{$image_url}/body-bg{$i}.png"></div>
                            {/for}
                        </div> 
                    </div>

                    <div class="control-grouplist"> 
                        <div class="control_label">Sticky Header</div>
                        <div class="control-tool">                        
                            <div class="switchOption stickyHeader">                            
                                <input type="radio" id="noSticky" name="sticky_header" value="no">
                                <label for="noSticky"><span></span></label>
                                <input type="radio" id="yesSticky" name="sticky_header" value="yes">
                                <label for="yesSticky"><span></span></label>
                                <span class="slider"></span>
                            </div>                        
                        </div>
                    </div>

                    <div class="control-grouplist"> 
                        <div class="control_label">Border Radius</div>
                        <div class="control-tool">                        
                            <div class="switchOption borderRadius">                            
                                <input type="radio" id="noRadius" name="border_radius" value="no">
                                <label for="noRadius"><span></span></label>
                                <input type="radio" id="yesRadius" name="border_radius" value="yes">
                                <label for="yesRadius"><span></span></label>
                                <span class="slider"></span>
                            </div>                        
                        </div>
                    </div>

                    <div class="control-grouplist"> 
                        <div class="control_label">Product Color Variant</div>
                        <div class="control-tool">                        
                            <div class="switchOption ProductVariant">                            
                                <input type="radio" id="noVariant" name="product_variant" value="no">
                                <label for="noVariant"><span></span></label>
                                <input type="radio" id="yesVariant" name="product_variant" value="yes">
                                <label for="yesVariant"><span></span></label>
                                <span class="slider"></span>
                            </div>                        
                        </div>
                    </div>

                </div>
            </div>
 
            <div class="control-group-wrapper control-reset">
                <button class="reset_settings btn btn-primary" id="resetSettings">Reset Settings</button>
            </div>
    </div>
</div>
</div>


