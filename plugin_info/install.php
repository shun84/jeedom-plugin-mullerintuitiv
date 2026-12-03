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

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

// Fonction exécutée automatiquement après l'installation du plugin
function mullerintuitiv_install() {

}

/**
 * Mise à jour, y compris depuis la version de 2022. Aucun appel au cloud : tout se fait dans la base.
 */
function mullerintuitiv_update(): void
{
    // Mot de passe et jetons : réenregistrés pour être chiffrés
    foreach (['mdp', 'access_token', 'refresh_token'] as $key) {
        $value = config::byKey($key, 'mullerintuitiv');
        if ($value != '') {
            config::save($key, $value, 'mullerintuitiv');
        }
    }
    foreach (mullerintuitiv::byType('mullerintuitiv') as $eqLogic) {
        try {
            // Maison de la version 2022 : identifiant « mullerintuitiv_home » sans l'id de la maison
            if ($eqLogic->getLogicalId() === 'mullerintuitiv_home' && $eqLogic->getConfiguration('mullerintuitiv_id') != '') {
                $eqLogic->setLogicalId('mullerintuitiv_home_' . $eqLogic->getConfiguration('mullerintuitiv_id'));
                $eqLogic->setConfiguration('mullerintuitiv_type', 'home');
            }
            // Couleurs de fond posées par les anciennes actions : le nouveau widget colore selon le mode
            $parameters = $eqLogic->getDisplay('parameters');
            if (is_array($parameters) && isset($parameters['style'])) {
                unset($parameters['style']);
                $eqLogic->setDisplay('parameters', $parameters);
            }
            // Consommation : en kWh (l'unité affichée était « w »)
            $energy = $eqLogic->getCmd('info', 'energy');
            if (is_object($energy) && $energy->getUnite() !== 'kWh') {
                $energy->setUnite('kWh');
                $energy->save();
            }
            $eqLogic->setChanged(true);
            $eqLogic->save();
        } catch (Throwable $e) {
            log::add('mullerintuitiv', 'error', $eqLogic->getHumanName() . ' : ' . $e->getMessage());
        }
    }
}

// Fonction exécutée automatiquement après la suppression du plugin
function mullerintuitiv_remove() {

}
