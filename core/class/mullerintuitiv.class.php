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

/* * ***************************Includes********************************* */
require_once __DIR__  . '/../../core/php/mullerintuitiv.inc.php';


class mullerintuitiv extends eqLogic {

    /*     * *************************Attributs****************************** */
    public static array $_widgetPossibility = [
        'custom' => true,
        'custom::layout' => false
    ];

    /** Mot de passe et jetons chiffrés dans la base Jeedom. */
    public static $_encryptConfigKey = ['mdp', 'access_token', 'refresh_token'];

    protected const ICONWINDOWSON = '<i class="icon jeedom-fenetre-ouverte"></i>';
    protected const ICONWINDOWSOFF = '<i class="icon jeedom-fenetre-ferme"></i>';

    /** Fin « sans limite » renvoyée par l'API pour un mode non manuel. */
    protected const NO_END = 2147483647;

    /*     * ***********************Methode static*************************** */

    public static function templateWidget(): array
    {
        $return = ['info' => ['string' => []]];
        $return['info']['binary']['windows'] = [
            'template' => 'tmplicon',
            'replace' => [
                '#_icon_on_#' => self::ICONWINDOWSON,
                '#_icon_off_#' => self::ICONWINDOWSOFF
            ]
        ];
        $return['info']['string']['boost'] = [
            'template' => 'tmplmultistate',
            'test' => [
                [
                    'operation' => '#value# == \'in-progress\'',
                    'state_light' => '<span style=\'color: white; font-size: 15px; border-radius: 5px; background-color: #fdac51;\'><i class=\'fas fa-hand-paper\'></i> BOOST</span>',
                    'state_dark' => '<span style=\'color: white; font-size: 15px; border-radius: 5px; background-color: #fdac51;\'><i class=\'fas fa-hand-paper\'></i> BOOST</span>'
                ],
                [
                    'operation' => '#value# != \'in-progress\'',
                    'state_light' => '<span style=\'color: white; font-size: 15px; border-radius: 5px;\'><i class=\'fas fa-hand-paper\'></i> NO BOOST</span>',
                    'state_dark' => '<span style=\'color: white; font-size: 15px; border-radius: 5px;\'><i class=\'fas fa-hand-paper\'></i> NO BOOST</span>'
                ]
            ]
        ];
        return $return;
    }

    /** Identifiants changés dans la configuration : la session est rouverte au prochain appel. */
    public static function postConfig_login($_value): void
    {
        token::clear();
    }

    public static function postConfig_mdp($_value): void
    {
        token::clear();
    }

    /**
     * Bouton « Synchroniser » : crée la maison et ses pièces, puis lit leur état.
     * @throws Exception
     */
    public static function getSynMods(): void
    {
        foreach (homes::getHomes() as $home) {
            $eqhome = eqLogic::byLogicalId('mullerintuitiv_home_' . $home['id'], 'mullerintuitiv');
            if (!is_object($eqhome)) {
                $eqhome = new mullerintuitiv();
                $eqhome->setName($home['name']);
                $eqhome->setLogicalId('mullerintuitiv_home_' . $home['id']);
                $eqhome->setEqType_name('mullerintuitiv');
                $eqhome->setConfiguration('mullerintuitiv_id', $home['id']);
                $eqhome->setConfiguration('mullerintuitiv_type', 'home');
                $eqhome->setConfiguration('mullerintuitiv_therm_relay', $home['modules'][0]['id'] ?? '');
                $eqhome->setIsVisible(1);
                $eqhome->setIsEnable(1);
                $eqhome->setCategory('heating', 1);
                $eqhome->save();
            }
            foreach ($home['rooms'] ?? [] as $room) {
                $eqroom = eqLogic::byLogicalId('mullerintuitiv_' . $room['id'], 'mullerintuitiv');
                if (!is_object($eqroom)) {
                    $eqroom = new mullerintuitiv();
                    $eqroom->setName($room['name']);
                    $eqroom->setLogicalId('mullerintuitiv_' . $room['id']);
                    $eqroom->setEqType_name('mullerintuitiv');
                    $eqroom->setIsVisible(1);
                    $eqroom->setIsEnable(1);
                    $eqroom->setCategory('heating', 1);
                }
                $eqroom->setConfiguration('mullerintuitiv_id', $room['id']);
                $eqroom->setConfiguration('mullerintuitiv_type', $room['type'] ?? '');
                $eqroom->setConfiguration('mullerintuitiv_therm_relay', $room['therm_relay'] ?? '');
                $eqroom->setConfiguration('mullerintuitiv_home_id', $home['id']);
                $eqroom->save();
            }
        }
        self::refreshAll();
    }

    public static function cron10(): void
    {
        self::refreshAll();
    }

    /**
     * Une lecture pour tout le plugin : maisons et plannings, état des pièces, consommation du jour
     * (3 appels pour une maison), partagée par tous les équipements activés.
     */
    public static function refreshAll(string $_onlyHome = ''): void
    {
        $eqLogics = eqLogic::byType('mullerintuitiv', true);
        if (count($eqLogics) == 0) {
            return;
        }
        try {
            $homes = homes::getHomes();
        } catch (Throwable $e) {
            foreach ($eqLogics as $eqLogic) {
                $eqLogic->setOffline($e->getMessage());
            }
            return;
        }
        foreach ((array) $homes as $home) {
            if ($_onlyHome !== '' && $home['id'] !== $_onlyHome) {
                continue;
            }
            $roomIds = array_column($home['rooms'] ?? [], 'id');
            $members = [];
            foreach ($eqLogics as $eqLogic) {
                $id = (string) $eqLogic->getConfiguration('mullerintuitiv_id');
                if ($id === $home['id'] || in_array($id, $roomIds, true)) {
                    $members[] = $eqLogic;
                }
            }
            if (count($members) == 0) {
                continue;
            }
            try {
                $status = [];
                foreach (rooms::getRooms($home['id']) as $room) {
                    $status[$room['id']] = $room;
                }
            } catch (Throwable $e) {
                foreach ($members as $eqLogic) {
                    $eqLogic->setOffline($e->getMessage());
                }
                continue;
            }
            $energy = self::readEnergy($home, $members);
            foreach ($members as $eqLogic) {
                if ($eqLogic->isHome()) {
                    $eqLogic->applyHome($home);
                } elseif (isset($status[$eqLogic->getConfiguration('mullerintuitiv_id')])) {
                    $eqLogic->applyRoom($home, $status[$eqLogic->getConfiguration('mullerintuitiv_id')], $energy);
                }
            }
        }
    }

    /** Consommation du jour (kWh) de toutes les pièces en un seul appel ; [] si indisponible. */
    private static function readEnergy(array $home, array $members): array
    {
        $rooms = [];
        foreach ($members as $eqLogic) {
            if (!$eqLogic->isHome() && is_object($eqLogic->getCmd('info', 'energy'))) {
                $rooms[] = [(string) $eqLogic->getConfiguration('mullerintuitiv_id'), (string) $eqLogic->getConfiguration('mullerintuitiv_therm_relay')];
            }
        }
        if (count($rooms) == 0) {
            return [];
        }
        try {
            $result = (new mullerintuitivApi())->getRoomsMeasure($rooms, token::getAccesToken(), strtotime('today 23:59:59'), strtotime('today'), '1day', $home['id']);
        } catch (Throwable $e) {
            log::add('mullerintuitiv', 'debug', 'Consommation indisponible : ' . $e->getMessage());
            return [];
        }
        $energy = [];
        foreach ($result['body']['home']['rooms'] ?? [] as $i => $room) {
            $id = $room['id'] ?? ($rooms[$i][0] ?? null);
            $value = $room['measures'][0]['value'][0][0] ?? null;
            if ($id !== null && is_numeric($value)) {
                $energy[$id] = round($value / 1000, 3);
            }
        }
        return $energy;
    }

    /** Libellés enregistrés dans les commandes « Mode » (inchangés pour les scénarios). */
    public static function replaceMode(string $mode)
    {
        $labels = [
            'schedule' => 'Home',
            'home' => 'Home',
            mullerintuitivApi::MODE['HG'] => 'Hors Gel',
            mullerintuitivApi::MODE['ABSENT'] => 'Absent',
            'manual' => 'Manuel',
            mullerintuitivApi::MODE['OFF'] => 'Arreter',
            'max' => 'Boost',
        ];
        return $labels[$mode] ?? ($mode === '' ? false : ucfirst($mode));
    }

    /*     * *********************Méthodes d'instance************************* */

    public function isHome(): bool
    {
        return $this->getConfiguration('mullerintuitiv_type') === 'home' || strpos((string) $this->getLogicalId(), 'mullerintuitiv_home') === 0;
    }

    public function setOffline(string $_message): void
    {
        if ($this->getCache('offline', 0) != 1) {
            log::add('mullerintuitiv', 'warning', $this->getHumanName() . ' : ' . $_message);
            $this->setCache('offline', 1);
        }
        $this->checkAndUpdateCmd('online', 0);
    }

    private function setOnline(): void
    {
        if ($this->getCache('offline', 0) == 1) {
            log::add('mullerintuitiv', 'info', $this->getHumanName() . ' : ' . __('cloud Intuis de nouveau joignable', __FILE__));
            $this->setCache('offline', 0);
        }
        $this->checkAndUpdateCmd('online', 1);
    }

    /** Maison : mode, planning actif (et liste des plannings), prochaine chauffe. */
    public function applyHome(array $home): void
    {
        $this->setOnline();
        $this->checkAndUpdateCmd('therm_mode', self::replaceMode((string) ($home['therm_mode'] ?? '')));
        $this->setCache('default_duration', (int) ($home['therm_setpoint_default_duration'] ?? 180));
        $schedules = self::thermSchedules($home);
        $set = $this->getCmd('action', 'setschedule');
        if (is_object($set)) {
            $list = [];
            foreach ($schedules as $i => $schedule) {
                $list[] = $i . '|' . str_replace(['|', ';'], ' ', $schedule['name']);
            }
            if ($set->getConfiguration('listValue') !== implode(';', $list)) {
                $set->setConfiguration('listValue', implode(';', $list));
                $set->save();
            }
        }
        foreach ($schedules as $i => $schedule) {
            if (!empty($schedule['selected'])) {
                $this->checkAndUpdateCmd('getschedule', $i);
            }
        }
        $this->checkAndUpdateCmd('getchauffe', self::nextHeating($home));
    }

    /** Pièce : température, consigne, mode, fin du mode manuel, fenêtre, boost, consommation. */
    public function applyRoom(array $home, array $room, array $energy): void
    {
        $this->setOnline();
        if ($this->getConfiguration('mullerintuitiv_home_id') !== $home['id']) {
            $this->setConfiguration('mullerintuitiv_home_id', $home['id']);
            $this->save(true);
        }
        $this->setCache('default_duration', (int) ($home['therm_setpoint_default_duration'] ?? 180));
        if (isset($room['therm_measured_temperature']) && is_numeric($room['therm_measured_temperature'])) {
            $this->checkAndUpdateCmd('therm_measured_temperature', $room['therm_measured_temperature']);
        }
        if (isset($room['therm_setpoint_temperature']) && is_numeric($room['therm_setpoint_temperature'])) {
            $this->checkAndUpdateCmd('therm_setpoint_temperature', $room['therm_setpoint_temperature']);
        }
        $mode = (string) ($room['therm_setpoint_mode'] ?? '');
        $this->checkAndUpdateCmd('therm_setpoint_mode', self::replaceMode($mode));
        $end = (int) ($room['therm_setpoint_end_time'] ?? self::NO_END);
        $this->checkAndUpdateCmd('therm_setpoint_end', $mode === 'manual' && $end > time() && $end < self::NO_END ? date('H:i', $end) : '');
        if (isset($room['open_window'])) {
            $this->checkAndUpdateCmd('open_window', $room['open_window'] ? 1 : 0);
        }
        if (isset($room['boost_status']) && is_object($this->getCmd('info', 'boost'))) {
            $this->checkAndUpdateCmd('boost', $room['boost_status']);
        }
        if (isset($energy[$this->getConfiguration('mullerintuitiv_id')])) {
            $this->checkAndUpdateCmd('energy', $energy[$this->getConfiguration('mullerintuitiv_id')]);
        }
    }

    /** Plannings de chauffage de la maison (type « therm »), dans l'ordre de l'API. */
    public static function thermSchedules(array $home): array
    {
        $list = [];
        foreach ($home['therm_schedules'] ?? $home['schedules'] ?? [] as $schedule) {
            if (($schedule['type'] ?? 'therm') === 'therm' && isset($schedule['name'], $schedule['id'])) {
                $list[] = $schedule;
            }
        }
        return $list;
    }

    /**
     * Zone en cours du planning actif et heure du prochain changement : « Nuit -> 06:30 ».
     * Le planning compte en minutes depuis lundi 00:00, à l'heure de la maison.
     */
    public static function nextHeating(array $home, ?int $_now = null): string
    {
        $schedule = null;
        foreach (self::thermSchedules($home) as $candidate) {
            if (!empty($candidate['selected'])) {
                $schedule = $candidate;
            }
        }
        if ($schedule === null || empty($schedule['timetable'])) {
            return 'En cours';
        }
        try {
            $tz = new DateTimeZone($home['timezone'] ?? date_default_timezone_get());
        } catch (Exception $e) {
            $tz = new DateTimeZone(date_default_timezone_get());
        }
        $now = new DateTime('@' . ($_now ?? time()));
        $now->setTimezone($tz);
        $minute = ((int) $now->format('N') - 1) * 1440 + (int) $now->format('G') * 60 + (int) $now->format('i');
        $timetable = $schedule['timetable'];
        usort($timetable, function ($a, $b) {
            return $a['m_offset'] <=> $b['m_offset'];
        });
        // Plage en cours : la dernière commencée (celle de la fin de semaine si aucune ne l'est encore)
        $count = count($timetable);
        $position = $count - 1;
        foreach ($timetable as $i => $slot) {
            if ($slot['m_offset'] <= $minute) {
                $position = $i;
            }
        }
        $current = $timetable[$position];
        // Prochain vrai changement : une plage d'une autre zone (une plage qui reprend la même zone ne change rien)
        $next = $timetable[($position + 1) % $count];
        for ($step = 1; $step < $count; $step++) {
            $candidate = $timetable[($position + $step) % $count];
            if ($candidate['zone_id'] !== $current['zone_id']) {
                $next = $candidate;
                break;
            }
        }
        $names = [];
        foreach ($schedule['zones'] ?? [] as $zone) {
            $names[$zone['id']] = $zone['name'] !== '' ? $zone['name'] : 'Zone ' . $zone['id'];
        }
        $at = $next['m_offset'] % 1440;
        return ($names[$current['zone_id']] ?? 'Zone') . ' -> ' . sprintf('%02d:%02d', intdiv($at, 60), $at % 60);
    }

    /** Zones par type Intuis : [libellé si la zone n'a pas de nom, couleur, icône] */
    const ZONE_TYPES = [
        0 => ['Confort', '#F4C542', 'fa-sun'],
        1 => ['Nuit', '#74BEF9', 'fa-moon'],
        2 => ['Absent', '#9B8BD4', 'fa-sign-out-alt'],
        3 => ['Hors gel', '#AED6F1', 'fa-snowflake'],
        4 => ['Personnalisé', '#55BBBF', 'fa-bullseye'],
        5 => ['Économie', '#62C389', 'fa-leaf'],
        8 => ['À la maison', '#E8822A', 'fa-home'],
    ];

    /**
     * Semaine d'un planning : 7 jours (lundi d'abord), chacun une liste de plages [zone, début, fin] en minutes du jour.
     * Une plage qui continue la même zone est fusionnée ; la nuit qui déborde de la veille ouvre le jour.
     */
    public static function scheduleDays(array $schedule): array
    {
        $timetable = $schedule['timetable'] ?? [];
        usort($timetable, function ($a, $b) {
            return $a['m_offset'] <=> $b['m_offset'];
        });
        $days = array_fill(0, 7, []);
        if (count($timetable) == 0) {
            return $days;
        }
        for ($day = 0; $day < 7; $day++) {
            $start = $day * 1440;
            // Zone active à minuit : la dernière plage commencée avant (celle de dimanche soir pour lundi)
            $zone = end($timetable)['zone_id'];
            foreach ($timetable as $slot) {
                if ($slot['m_offset'] <= $start) {
                    $zone = $slot['zone_id'];
                }
            }
            $segments = [[$zone, 0, 1440]];
            foreach ($timetable as $slot) {
                if ($slot['m_offset'] <= $start || $slot['m_offset'] >= $start + 1440) {
                    continue;
                }
                $at = $slot['m_offset'] - $start;
                $last = count($segments) - 1;
                if ($segments[$last][0] === $slot['zone_id']) {
                    continue;
                }
                $segments[$last][2] = $at;
                $segments[] = [$slot['zone_id'], $at, 1440];
            }
            $days[$day] = $segments;
        }
        return $days;
    }

    /** Fenêtre « Planning » : un onglet par planning, une barre par jour, repère de l'heure actuelle. */
    public static function renderSchedules(array $homes, ?int $_now = null): string
    {
        $e = function ($text) {
            return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
        };
        $hm = function ($minutes) {
            return sprintf('%02d:%02d', intdiv($minutes % 1440, 60), $minutes % 60);
        };
        $labels = ['Lun.', 'Mar.', 'Mer.', 'Jeu.', 'Ven.', 'Sam.', 'Dim.'];
        $html = '';
        $tab = 0;
        foreach ($homes as $home) {
            try {
                $tz = new DateTimeZone($home['timezone'] ?? date_default_timezone_get());
            } catch (Exception $ex) {
                $tz = new DateTimeZone(date_default_timezone_get());
            }
            $now = new DateTime('@' . ($_now ?? time()));
            $now->setTimezone($tz);
            $today = (int) $now->format('N') - 1;
            $minute = (int) $now->format('G') * 60 + (int) $now->format('i');
            $schedules = self::thermSchedules($home);
            $html .= '<div class="itp-home">';
            if (count($homes) > 1) {
                $html .= '<h4>' . $e($home['name'] ?? '') . '</h4>';
            }
            if (count($schedules) == 0) {
                $html .= '<div class="alert alert-info">{{Aucun planning de chauffage}}</div></div>';
                continue;
            }
            $html .= '<div class="itp-tabs">';
            foreach ($schedules as $i => $schedule) {
                $active = !empty($schedule['selected']);
                $html .= '<button type="button" class="itp-tab' . ($active ? ' itp-current' : '') . '" data-itp="' . ($tab + $i) . '">' . $e($schedule['name']) . ($active ? ' <span class="itp-badge">{{actif}}</span>' : '') . '</button>';
            }
            $html .= '</div>';
            foreach ($schedules as $i => $schedule) {
                $active = !empty($schedule['selected']);
                $zones = [];
                foreach ($schedule['zones'] ?? [] as $zone) {
                    $type = self::ZONE_TYPES[(int) ($zone['type'] ?? 4)] ?? self::ZONE_TYPES[4];
                    $temps = array_column($zone['rooms_temp'] ?? [], 'temp');
                    $zones[$zone['id']] = [
                        'name' => ($zone['name'] ?? '') !== '' ? $zone['name'] : $type[0],
                        'color' => $type[1],
                        'icon' => $type[2],
                        'temp' => count($temps) == 0 ? '' : (min($temps) == max($temps) ? min($temps) . ' °C' : min($temps) . ' à ' . max($temps) . ' °C'),
                    ];
                }
                $html .= '<div class="itp-pane" data-itp-pane="' . ($tab + $i) . '"' . ($active || ($i == 0 && !array_filter(array_column($schedules, 'selected'))) ? '' : ' style="display:none"') . '>';
                $html .= '<div class="itp-scale"><span></span><div>' . implode('', array_map(function ($h) {
                    return '<i style="left:' . round($h / 24 * 100, 3) . '%">' . $h . 'h</i>';
                }, [0, 6, 12, 18, 24])) . '</div></div>';
                foreach (self::scheduleDays($schedule) as $day => $segments) {
                    $html .= '<div class="itp-day' . ($active && $day == $today ? ' itp-today' : '') . '"><span>' . $labels[$day] . '</span><div class="itp-bar">';
                    foreach ($segments as $segment) {
                        $zone = $zones[$segment[0]] ?? ['name' => 'Zone ' . $segment[0], 'color' => '#888', 'icon' => 'fa-bullseye', 'temp' => ''];
                        $width = ($segment[2] - $segment[1]) / 1440 * 100;
                        $title = $zone['name'] . ' : ' . $hm($segment[1]) . ' – ' . ($segment[2] == 1440 ? '24:00' : $hm($segment[2])) . ($zone['temp'] !== '' ? ' (' . $zone['temp'] . ')' : '');
                        $html .= '<div class="itp-seg" style="width:' . round($width, 3) . '%;background:' . $zone['color'] . '" title="' . $e($title) . '">'
                            . ($width >= 9 ? $e($hm($segment[1])) : '') . '</div>';
                    }
                    if ($active && $day == $today) {
                        $html .= '<div class="itp-now" style="left:' . round($minute / 1440 * 100, 3) . '%" title="' . $e('{{Maintenant}} ' . $hm($minute)) . '"></div>';
                    }
                    $html .= '</div></div>';
                }
                $html .= '<div class="itp-legend">';
                foreach ($zones as $zone) {
                    $html .= '<span><i class="fas ' . $zone['icon'] . '" style="color:' . $zone['color'] . '"></i> ' . $e($zone['name']) . ($zone['temp'] !== '' ? ' <small>' . $e($zone['temp']) . '</small>' : '') . '</span>';
                }
                if (isset($schedule['away_temp']) || isset($schedule['hg_temp'])) {
                    $html .= '<span class="itp-muted">{{Absent}} ' . $e($schedule['away_temp'] ?? '?') . ' °C · {{Hors gel}} ' . $e($schedule['hg_temp'] ?? '?') . ' °C</span>';
                }
                $html .= '</div></div>';
            }
            $tab += count($schedules);
            $html .= '</div>';
        }
        return $html;
    }

    /** Maison de l'équipement : la sienne, ou celle de la pièce (retrouvée une fois si besoin). */
    public function homeId(): string
    {
        if ($this->isHome()) {
            return (string) $this->getConfiguration('mullerintuitiv_id');
        }
        $homeId = (string) $this->getConfiguration('mullerintuitiv_home_id');
        if ($homeId !== '') {
            return $homeId;
        }
        foreach (homes::getHomes() as $home) {
            if (in_array($this->getConfiguration('mullerintuitiv_id'), array_column($home['rooms'] ?? [], 'id'), true)) {
                $this->setConfiguration('mullerintuitiv_home_id', $home['id']);
                $this->save(true);
                return $home['id'];
            }
        }
        throw new Exception(__('Maison de cette pièce introuvable : relancez la synchronisation', __FILE__));
    }

    /** Ordre au cloud, journalisé ; valeurs affichées tout de suite, puis relecture de la maison. */
    public function order(string $_label, callable $_send, array $_optimistic = []): void
    {
        log::add('mullerintuitiv', 'info', $this->getHumanName() . ' : ' . $_label);
        $homeId = $this->homeId();
        $_send($homeId);
        foreach ($_optimistic as $logicalId => $value) {
            $this->checkAndUpdateCmd($logicalId, $value);
        }
        // Le cloud met un instant à refléter l'ordre
        sleep(2);
        self::refreshAll($homeId);
    }

    /** Crée une commande absente ; une commande existante garde son nom et ses réglages. */
    private function ensureCmd(string $logicalId, string $name, string $type, string $subType, array $options = []): mullerintuitivCmd
    {
        $cmd = $this->getCmd(null, $logicalId);
        if (is_object($cmd)) {
            return $cmd;
        }
        $cmd = new mullerintuitivCmd();
        $cmd->setName($name);
        $cmd->setLogicalId($logicalId);
        $cmd->setEqLogic_id($this->getId());
        $cmd->setType($type);
        $cmd->setSubType($subType);
        $cmd->setGeneric_type($options['generic'] ?? ($type == 'info' ? 'GENERIC_INFO' : 'GENERIC_ACTION'));
        foreach (['unit' => 'setUnite', 'visible' => 'setIsVisible', 'history' => 'setIsHistorized'] as $key => $setter) {
            if (isset($options[$key])) {
                $cmd->$setter($options[$key]);
            }
        }
        if (isset($options['icon'])) {
            $cmd->setDisplay('icon', $options['icon']);
        }
        if (isset($options['template'])) {
            $cmd->setTemplate('dashboard', $options['template']);
            $cmd->setTemplate('mobile', $options['template']);
        }
        foreach ($options['config'] ?? [] as $key => $value) {
            $cmd->setConfiguration($key, $value);
        }
        if (isset($options['value'])) {
            $cmd->setValue($options['value']->getId());
        }
        $cmd->save();
        return $cmd;
    }

    /**
     * @throws Exception
     */
    public function postSave(): void
    {
        $this->ensureCmd('online', 'Connecté', 'info', 'binary', ['history' => 1]);
        if ($this->isHome()) {
            $mode = $this->ensureCmd('therm_mode', 'Mode', 'info', 'string', ['generic' => 'THERMOSTAT_MODE']);
            $this->ensureCmd('homemodehome', 'Home', 'action', 'other', ['generic' => 'THERMOSTAT_SET_MODE', 'icon' => '<i class="icon maison-home63"></i>', 'value' => $mode]);
            $this->ensureCmd('homemodefrost', 'Hors Gel', 'action', 'other', ['generic' => 'THERMOSTAT_SET_MODE', 'icon' => '<i class="icon nature-snowflake"></i>', 'value' => $mode]);
            $this->ensureCmd('homemodeaway', 'Absent', 'action', 'other', ['generic' => 'THERMOSTAT_SET_MODE', 'icon' => '<i class="fas fa-sign-out-alt"></i>', 'value' => $mode]);
            $schedule = $this->ensureCmd('getschedule', 'Récupération du planning', 'info', 'string', ['visible' => 0]);
            // La liste des plannings est remplie à la lecture du cloud
            $this->ensureCmd('setschedule', 'Appliquer le planning', 'action', 'select', ['value' => $schedule]);
            $this->ensureCmd('getchauffe', 'Prochaine chauffe', 'info', 'string');
            return;
        }
        $this->ensureCmd('therm_measured_temperature', 'Temperature', 'info', 'numeric', ['unit' => '°C', 'history' => 1, 'generic' => 'THERMOSTAT_TEMPERATURE', 'template' => 'line', 'icon' => '<i class="icon jeedom-thermometre-celcius"></i>']);
        $setpoint = $this->ensureCmd('therm_setpoint_temperature', 'Thermostat', 'info', 'numeric', ['unit' => '°C', 'visible' => 0, 'history' => 1, 'generic' => 'THERMOSTAT_SETPOINT']);
        $this->ensureCmd('setconstemp', 'Action Consigne Temperature', 'action', 'slider', ['generic' => 'THERMOSTAT_SET_SETPOINT', 'template' => 'button', 'config' => ['minValue' => 7, 'maxValue' => 30, 'step' => 0.5], 'value' => $setpoint]);
        $mode = $this->ensureCmd('therm_setpoint_mode', 'Mode', 'info', 'string', ['generic' => 'THERMOSTAT_MODE']);
        $this->ensureCmd('therm_setpoint_end', 'Fin du mode manuel', 'info', 'string', ['visible' => 0]);
        $this->ensureCmd('roommodehome', 'Home', 'action', 'other', ['generic' => 'THERMOSTAT_SET_MODE', 'icon' => '<i class="icon maison-home63"></i>', 'value' => $mode]);
        $this->ensureCmd('roommodefrost', 'Hors Gel', 'action', 'other', ['generic' => 'THERMOSTAT_SET_MODE', 'icon' => '<i class="icon nature-snowflake"></i>', 'value' => $mode]);
        $this->ensureCmd('roommodeoff', 'Off', 'action', 'other', ['generic' => 'THERMOSTAT_SET_MODE', 'icon' => '<i class="fas fa-stop"></i>', 'value' => $mode]);
        $window = $this->ensureCmd('open_window', 'Fenêtre', 'info', 'binary', ['generic' => 'OPENING_WINDOW', 'template' => 'mullerintuitiv::windows']);
        $this->ensureCmd('windowsopen', 'Ouverture de la fenêtre', 'action', 'other', ['icon' => self::ICONWINDOWSON, 'value' => $window]);
        $this->ensureCmd('windowsclose', 'Fermeture de la fenêtre', 'action', 'other', ['icon' => self::ICONWINDOWSOFF, 'value' => $window]);
        if ($this->getConfiguration('mullerintuitiv_type') === 'bathroom') {
            $this->ensureCmd('boost', 'Boost', 'info', 'string', ['template' => 'mullerintuitiv::boost']);
        }
        $this->ensureCmd('energy', 'Consommation', 'info', 'numeric', ['unit' => 'kWh', 'history' => 1, 'generic' => 'CONSUMPTION', 'template' => 'line']);
    }

    /** Widget : maison (mode, planning, prochaine chauffe) ou pièce (température, consigne, mode, fenêtre). */
    public function toHtml($_version = 'dashboard')
    {
        $replace = $this->preToHtml($_version);
        if (!is_array($replace)) {
            return $replace;
        }
        $version = jeedom::versionAlias($_version);
        $data = ['type' => $this->isHome() ? 'home' : 'room', 'info' => [], 'actions' => [], 'schedules' => [], 'mobile' => $version == 'mobile'];
        foreach ($this->getCmd('info') as $cmd) {
            $data['info'][$cmd->getLogicalId()] = ['id' => intval($cmd->getId()), 'value' => $cmd->execCmd(), 'history' => $cmd->getIsHistorized() == 1];
        }
        $set = $this->getCmd('action', 'setschedule');
        if (is_object($set)) {
            foreach (explode(';', (string) $set->getConfiguration('listValue')) as $item) {
                $parts = explode('|', $item, 2);
                if (count($parts) == 2) {
                    $data['schedules'][] = ['index' => $parts[0], 'name' => $parts[1]];
                }
            }
        }
        // Boutons seulement pour un utilisateur autorisé à exécuter
        if ($this->hasRight('x')) {
            foreach (['homemodehome', 'homemodefrost', 'homemodeaway', 'setschedule', 'setconstemp', 'roommodehome', 'roommodefrost', 'roommodeoff', 'windowsopen', 'windowsclose'] as $logicalId) {
                $cmd = $this->getCmd('action', $logicalId);
                if (is_object($cmd)) {
                    $data['actions'][$logicalId] = intval($cmd->getId());
                }
            }
        }
        $id = 'intuisW' . $this->getId() . '_' . mt_rand();
        $replace['#cmd#'] = '<div class="itw" id="' . $id . '"></div><script>' . file_get_contents(__DIR__ . '/../../desktop/js/widget.js')
            . "\nintuisWidget.init(" . json_encode($id) . ', ' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . ')</script>';
        $replace['#eqLogic_class#'] = 'eqLogic_layout_default';
        return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'eqLogic')));
    }
}

class mullerintuitivCmd extends cmd {

    /** Modes : logicalId => [mode envoyé, libellé du journal, libellé enregistré] */
    const HOME_MODES = [
        'homemodehome' => ['schedule', 'maison en mode planning', 'Home'],
        'homemodefrost' => ['hg', 'maison en hors gel', 'Hors Gel'],
        'homemodeaway' => ['away', 'maison en mode absent', 'Absent'],
    ];
    const ROOM_MODES = [
        'roommodehome' => ['home', 'pièce en mode planning', 'Home'],
        'roommodefrost' => ['hg', 'pièce en hors gel', 'Hors Gel'],
        'roommodeoff' => ['off', 'pièce à l\'arrêt', 'Arreter'],
    ];

    /**
     * @throws Exception
     */
    public function execute($_options = []): void
    {
        /** @var mullerintuitiv $eqLogic */
        $eqLogic = $this->getEqLogic();
        $logicalId = $this->getLogicalId();
        $id = (string) $eqLogic->getConfiguration('mullerintuitiv_id');

        if (isset(self::HOME_MODES[$logicalId]) && $eqLogic->isHome()) {
            list($mode, $label, $stored) = self::HOME_MODES[$logicalId];
            $eqLogic->order($label, function ($homeId) use ($mode) {
                homes::setModeHome($mode, $homeId);
            }, ['therm_mode' => $stored]);
            return;
        }
        if ($logicalId === 'setschedule' && $eqLogic->isHome()) {
            $index = isset($_options['select']) && is_numeric($_options['select']) ? (int) $_options['select'] : -1;
            $eqLogic->order('changement de planning', function ($homeId) use ($index) {
                foreach (homes::getHomes() as $home) {
                    if ($home['id'] !== $homeId) {
                        continue;
                    }
                    $schedules = mullerintuitiv::thermSchedules($home);
                    if (!isset($schedules[$index])) {
                        throw new Exception(__('Planning inconnu', __FILE__));
                    }
                    homes::setSwitchHomeSchedule($schedules[$index]['id'], $homeId);
                    return;
                }
                throw new Exception(__('Maison introuvable', __FILE__));
            }, ['getschedule' => $index]);
            return;
        }
        if ($eqLogic->isHome()) {
            return;
        }
        if (isset(self::ROOM_MODES[$logicalId])) {
            list($mode, $label, $stored) = self::ROOM_MODES[$logicalId];
            $eqLogic->order($label, function ($homeId) use ($id, $mode) {
                rooms::setRoomMode($id, $mode, $homeId);
            }, ['therm_setpoint_mode' => $stored, 'therm_setpoint_end' => '']);
            return;
        }
        if ($logicalId === 'setconstemp') {
            $value = isset($_options['slider']) && is_numeric($_options['slider']) ? round((float) $_options['slider'] * 2) / 2 : null;
            if ($value === null || $value < 5 || $value > 30) {
                throw new Exception(__('Consigne entre 5 et 30 °C', __FILE__));
            }
            $minutes = max(1, (int) $eqLogic->getCache('default_duration', 180));
            $end = time() + 60 * $minutes;
            $eqLogic->order('consigne ' . $value . ' °C pendant ' . $minutes . ' min', function ($homeId) use ($id, $value, $end) {
                rooms::setRoomTemperature($id, $value, $end, $homeId);
            }, ['therm_setpoint_temperature' => $value, 'therm_setpoint_mode' => 'Manuel', 'therm_setpoint_end' => date('H:i', $end)]);
            return;
        }
        if ($logicalId === 'windowsopen' || $logicalId === 'windowsclose') {
            $open = $logicalId === 'windowsopen';
            $eqLogic->order($open ? 'mode fenêtre ouverte' : 'fin du mode fenêtre ouverte', function ($homeId) use ($id, $open) {
                rooms::setRoomWindows($id, $open, $homeId);
            }, ['open_window' => $open ? 1 : 0]);
        }
    }
}
