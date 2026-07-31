'use strict';

$(function () {
    // CONFIG
    let mainClass = '.countdown';
    let OffsetLocation = +5.5;
    let runningClass = '.running'; //optionnel
    let endedClass = ".ended"; //optionnel

    // INIT
    let date, fixTime, index = 0, extraClass, initText, zeroPad;
    $(mainClass).each(function () {
        index++;
        date = $(this).attr('data-Date');
        fixTime = $(this).attr('data-fixTime');
        zeroPad = $(this).attr('data-zeroPad');
        extraClass = 'd_' + index;

        $(this).addClass(extraClass);
        $(this).css('display', 'block');

        if (fixTime != undefined) date = getFixDate(fixTime);

        if ($('.' + extraClass + ' ' + runningClass + ' timer').length) {
            initText = $('.' + extraClass + ' ' + runningClass + ' timer').text();
        } else {
            initText = $(this).text();
        }

        $('.' + extraClass + ' ' + runningClass).css('display', 'flex');
        $('.' + extraClass + ' ' + endedClass).css('display', 'none');

        dateReplace(extraClass, date, fixTime, initText, zeroPad);
        setInterval(dateReplace, 1000, extraClass, date, fixTime, initText, zeroPad);
    });

    function dateReplace(extraClass, date, fixTime, initText, zeroPad) {
        let dif = timeDistance(date, fixTime);
        let zeroPadArr = zeroPad != undefined ? JSON.parse(zeroPad) : {};

        if (dif.every(value => value === 0)) {
            $('.' + extraClass + ' timer .days').text('00');
            $('.' + extraClass + ' timer .hours').text('00');
            $('.' + extraClass + ' timer .minutes').text('00');
            $('.' + extraClass + ' timer .seconds').text('00');
            return;
        }

        dif = dif.map(value => isNaN(value) ? 0 : value);
        
        if (zeroPadArr['Days'] !== "false") dif[0] = String(dif[0]).padStart(2, '0');
        if (zeroPadArr['Hours'] !== "false") dif[1] = String(dif[1]).padStart(2, '0');
        if (zeroPadArr['Minutes'] !== "false") dif[2] = String(dif[2]).padStart(2, '0');
        if (zeroPadArr['Seconds'] !== "false") dif[3] = String(dif[3]).padStart(2, '0');

        $('.' + extraClass + ' timer .days').text(dif[0]);
        $('.' + extraClass + ' timer .hours').text(dif[1]);
        $('.' + extraClass + ' timer .minutes').text(dif[2]);
        $('.' + extraClass + ' timer .seconds').text(dif[3]);
    }

    function timeDistance(date, fixTime) {
        var date1 = new Date(date);
        let date2, d, utc;
        d = new Date();
        utc = d.getTime() + (d.getTimezoneOffset() * 60000);
        date2 = fixTime != undefined ? new Date() : new Date(utc + (3600000 * OffsetLocation));

        var diff = date1.getTime() - date2;
        if (diff < 0) return [0, 0, 0, 0];

        var hh = Math.floor(diff / 1000 / 60 / 60);
        diff -= hh * 1000 * 60 * 60;
        var mm = Math.floor(diff / 1000 / 60);
        diff -= mm * 1000 * 60;
        var ss = Math.floor(diff / 1000);
        var dd = Math.floor(hh / 24);
        hh = dd > 0 ? hh - (dd * 24) : hh;

        return [dd, hh, mm, ss];
    }

    function getFixDate(fixTime) {
        var fixTimeDate = JSON.parse($('.' + extraClass).attr('data-fixTime'));
        var getFixTimeDate =
            (fixTimeDate['Days'] ? +fixTimeDate['Days'] * 60 * 24 : 0) +
            (fixTimeDate['Hours'] ? +fixTimeDate['Hours'] * 60 : 0) +
            (fixTimeDate['Minutes'] ? +fixTimeDate['Minutes'] : 0);
        var now = new Date();
        now.setMinutes(now.getMinutes() + getFixTimeDate);
        return now;
    }
});
