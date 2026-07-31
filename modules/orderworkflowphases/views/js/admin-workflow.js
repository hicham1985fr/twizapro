/**
 * Order Workflow Phases - Admin JavaScript
 */
(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', function() {

        // Animate phase distribution bars on page load
        var bars = document.querySelectorAll('.owp-bar-fill');
        if (bars.length) {
            bars.forEach(function(bar) {
                var targetWidth = bar.style.width;
                bar.style.width = '0%';
                setTimeout(function() {
                    bar.style.width = targetWidth;
                }, 100);
            });
        }

        // Color picker enhancement for phase form
        var colorInput = document.querySelector('input[name="color"]');
        if (colorInput && colorInput.type !== 'color') {
            var colorPicker = document.createElement('input');
            colorPicker.type = 'color';
            colorPicker.value = colorInput.value || '#3498db';
            colorPicker.style.cssText = 'width:40px;height:34px;border:none;cursor:pointer;margin-left:8px;vertical-align:middle;';
            colorPicker.addEventListener('input', function() {
                colorInput.value = this.value;
            });
            colorInput.addEventListener('input', function() {
                colorPicker.value = this.value;
            });
            colorInput.parentNode.insertBefore(colorPicker, colorInput.nextSibling);
        }

        // Icon preview
        var iconInput = document.querySelector('input[name="icon"]');
        if (iconInput) {
            var preview = document.createElement('span');
            preview.style.cssText = 'margin-left:10px;font-size:20px;vertical-align:middle;';
            preview.innerHTML = '<i class="' + (iconInput.value || 'icon-circle') + '"></i>';
            iconInput.parentNode.insertBefore(preview, iconInput.nextSibling);

            iconInput.addEventListener('input', function() {
                preview.innerHTML = '<i class="' + this.value + '"></i>';
            });
        }

    });

})();
