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

try {
    require_once __DIR__  . '/../../core/php/mullerintuitiv.inc.php';
    include_file('core', 'authentification', 'php');

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }
    
    /* Fonction permettant l'envoi de l'entête 'Content-Type: application/json'
       En V3 : indiquer l'argument 'true' pour contrôler le token d'accès Jeedom
       En V4 : autoriser l'exécution d'une méthode 'action' en GET en indiquant le(s) nom(s) de(s) action(s) dans un tableau en argument
    */
    ajax::init();

    if (init('action') == 'synmodules') {
        mullerintuitiv::getSynMods();
        ajax::success();
    }

    if (init('action') == 'getMullerintuitiv') {
        $object = jeeObject::byId(init('object_id'));

        if (!is_object($object)) {
            throw new Exception(__('Objet introuvable', __FILE__));
        }

        $return = ['object' => utils::o2a($object)];

        $date = [
            'start' => init('dateStart'),
            'end' => init('dateEnd'),
        ];

        if ($date['start'] == '') {
            $date['start'] = date('Y-m-d', strtotime('-1 months ' . date('Y-m-d')));
        }
        if ($date['end'] == '') {
            $date['end'] = date('Y-m-d', strtotime('+1 days ' . date('Y-m-d')));
        }
        $return['date'] = $date;

        $homes = [];
        foreach (homes::getHomes() as $home) {
            $homes[$home['id']] = $home;
        }
        $end = strtotime($date['end'] . ' 00:00:00 UTC');
        $start = strtotime($date['start'] . ' 00:00:00 UTC');
        $return['eqLogics'] = [];

        // Chaque équipement avec sa seule maison (une pièce n'est plus mesurée contre toutes les maisons)
        foreach ($object->getEqLogic(true, false, 'mullerintuitiv') as $eqLogic) {
            $entry = ['eqLogic' => utils::o2a($eqLogic), 'html' => $eqLogic->toHtml(init('version')), 'measures' => ['day' => [], 'week' => [], 'month' => []], 'error' => ''];
            try {
                $home = $homes[$eqLogic->homeId()] ?? null;
                if ($home === null) {
                    throw new Exception(__('Maison introuvable : relancez la synchronisation', __FILE__));
                }
                if ($eqLogic->isHome()) {
                    $entry['measures'] = measure::getHomeMeasures($home['modules'][0]['id'], $end, $start, $home['id']);
                } else {
                    $entry['measures'] = measure::getRoomMeasures($end, $start, (string) $eqLogic->getConfiguration('mullerintuitiv_id'), (string) $eqLogic->getConfiguration('mullerintuitiv_therm_relay'), $home['id']);
                }
            } catch (Throwable $e) {
                // Une mesure indisponible n'empêche pas d'afficher les autres
                $entry['error'] = $e->getMessage();
            }
            $return['eqLogics'][] = $entry;
        }

        ajax::success($return);
    }

    throw new Exception(__('Aucune méthode correspondante à : ', __FILE__) . init('action'));
    /*     * *********Catch exeption*************** */
} catch (Exception $e) {
    ajax::error(displayException($e), $e->getCode());
}

