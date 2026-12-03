<?php
/* This file is part of Jeedom.
*
* Jeedom is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* Jeedom is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* You should have received a copy of the GNU General Public License
* along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
*/

require_once __DIR__  . '/../../core/php/mullerintuitiv.inc.php';

if (!isConnect()) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

// Plannings de chauffage en lecture seule (une lecture du cloud) ; ils se modifient dans l'application Intuis
try {
    $content = mullerintuitiv::renderSchedules(homes::getHomes());
} catch (Exception $e) {
    $content = '<div class="alert alert-danger">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
}
?>
<style>
    .itp-tabs { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 12px; }
    .itp-tab { border: 1px solid rgba(128,128,128,.45); border-radius: 8px; background: transparent; color: inherit; padding: 5px 12px; cursor: pointer; }
    .itp-tab.itp-selected { background: #3498DB; border-color: #3498DB; color: #fff; }
    .itp-badge { font-size: .75em; padding: 1px 6px; border-radius: 8px; background: #27AE60; color: #fff; margin-left: 4px; }
    .itp-scale, .itp-day { display: flex; align-items: center; gap: 8px; }
    .itp-scale > span, .itp-day > span { flex: none; width: 38px; font-size: .9em; }
    .itp-scale > div { position: relative; flex: 1; height: 16px; font-size: .75em; opacity: .7; }
    .itp-scale i { position: absolute; transform: translateX(-50%); font-style: normal; }
    .itp-scale i:first-child { transform: none; }
    .itp-scale i:last-child { transform: translateX(-100%); }
    .itp-day { margin-bottom: 6px; }
    .itp-today > span { font-weight: bold; }
    .itp-bar { position: relative; flex: 1; display: flex; height: 26px; border-radius: 6px; overflow: hidden; }
    .itp-seg { height: 100%; color: #fff; font-size: .75em; line-height: 26px; padding-left: 4px; overflow: hidden; white-space: nowrap; box-shadow: inset -1px 0 rgba(0,0,0,.15); }
    .itp-now { position: absolute; top: 0; bottom: 0; width: 2px; background: #E74C3C; box-shadow: 0 0 0 1px rgba(255,255,255,.7); }
    .itp-legend { display: flex; flex-wrap: wrap; gap: 6px 16px; margin-top: 12px; font-size: .9em; }
    .itp-legend small, .itp-muted { opacity: .7; }
</style>
<div class="itp"><?php echo $content; ?></div>
<script>
(function () {
    var root = document.currentScript.previousElementSibling;
    // Onglets maison par maison
    function show(home, index) {
        home.querySelectorAll('[data-itp-pane]').forEach(function (pane) {
            pane.style.display = pane.getAttribute('data-itp-pane') === index ? '' : 'none';
        });
        home.querySelectorAll('.itp-tab').forEach(function (tab) {
            tab.classList.toggle('itp-selected', tab.getAttribute('data-itp') === index);
        });
    }
    root.addEventListener('click', function (event) {
        var tab = event.target.closest('.itp-tab');
        if (tab) show(tab.closest('.itp-home'), tab.getAttribute('data-itp'));
    });
    root.querySelectorAll('.itp-home').forEach(function (home) {
        var visible = home.querySelector('[data-itp-pane]:not([style*="none"])');
        if (visible) show(home, visible.getAttribute('data-itp-pane'));
    });
})();
</script>
