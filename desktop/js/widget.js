/* Widget Intuis : maison (mode, planning, prochaine chauffe) et pièce (température, consigne, mode, fenêtre) */
if (typeof window.intuisWidget !== 'object') {
  window.intuisWidget = (function () {
    var HEAT = '#E8822A'
    var BLUE = '#3498DB'
    var IDLE = '#7F8C8D'
    var RED = '#E74C3C'
    var MIN = 7
    var MAX = 30
    var DEBOUNCE = 1500
    // Libellés enregistrés par le plugin -> affichage et couleur
    var MODES = {
      'Home': ['Planning', '#27AE60'],
      'Manuel': ['Manuel', HEAT],
      'Hors Gel': ['Hors gel', '#5DADE2'],
      'Absent': ['Absent', BLUE],
      'Arreter': ['Arrêt', IDLE],
      'Boost': ['Boost', RED]
    }
    var STYLE = [
      // Version mobile : le thème jQuery Mobile ne doit pas restyler les boutons
      '.itw button,.itw select{text-transform:none;text-shadow:none;box-shadow:none;margin:0;min-height:0;font-family:inherit;letter-spacing:normal;box-sizing:border-box}',
      '.itw{width:100%;padding:4px 8px 8px;box-sizing:border-box;text-align:left}',
      '.itw-top{display:flex;align-items:center;gap:10px}',
      '.itw-icon{flex:none;width:46px;height:46px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.3em}',
      '.itw-info{flex:1;min-width:0}',
      '.itw-state{font-size:.95em;overflow-wrap:anywhere}',
      '.itw-badge{display:inline-block;font-size:.72em;padding:1px 7px;border-radius:10px;margin:2px 4px 0 0;background:rgba(128,128,128,.22)}',
      '.itw-temp{display:flex;align-items:center;justify-content:space-between;margin-top:10px}',
      '.itw-now{font-size:2.2em;font-weight:300;line-height:1}',
      '.itw-now small{font-size:.45em;margin-left:2px}',
      '.itw-set{text-align:center}',
      '.itw-caption{font-size:.72em;opacity:.8}',
      '.itw-set-row{display:flex;align-items:center;justify-content:center;gap:6px;margin-top:2px}',
      '.itw-set-value{font-size:1.2em;min-width:58px;text-align:center}',
      '.itw button{border:0;border-radius:8px;cursor:pointer;color:inherit;background:rgba(128,128,128,.18);font-size:.85em}',
      '.itw button:hover{background:rgba(128,128,128,.32)}',
      '.itw button[disabled]{opacity:.45;cursor:default}',
      '.itw .itw-round{width:30px;height:30px;border-radius:50%;font-size:1em}',
      '.itw-label{font-size:.75em;opacity:.85;margin-top:10px;margin-bottom:3px}',
      '.itw-modes{display:flex;gap:4px}',
      '.itw-modes button{flex:1;padding:6px 0}',
      '.itw .itw-on,.itw button.itw-on[disabled]{background:' + BLUE + ';color:#fff;opacity:1}',
      '.itw-row{display:flex;align-items:center;gap:8px;margin-top:8px;font-size:.88em}',
      '.itw-row span{flex:1;min-width:0}',
      '.itw-row button{flex:none;padding:5px 10px}',
      '.itw select{width:100%;padding:6px;border-radius:8px;border:1px solid rgba(128,128,128,.45);background:transparent;color:inherit;font-size:.85em}',
      '.itw select option{color:#000}',
      '.itw-msg{margin-top:6px;min-height:1.1em;font-size:.78em;overflow-wrap:anywhere}',
      '.itw-msg.itw-err{color:' + RED + '}',
      '.itw-alert{display:inline-block;margin-bottom:6px;font-size:.78em;padding:1px 7px;border-radius:10px;background:' + RED + ';color:#fff}',
      '.itw-off{opacity:.5}'
    ].join('')
    var widgets = {}
    var index = {}

    function css() {
      if (document.getElementById('intuisWidgetStyle')) return
      var style = document.createElement('style')
      style.id = 'intuisWidgetStyle'
      style.textContent = STYLE
      document.head.appendChild(style)
    }

    function esc(value) {
      var node = document.createElement('span')
      node.textContent = value === null || value === undefined ? '' : String(value)
      return node.innerHTML
    }

    function num(w, key) {
      var cmd = w.data.info[key]
      var n = cmd ? parseFloat(cmd.value) : NaN
      return isNaN(n) ? null : n
    }

    function text(w, key) {
      var cmd = w.data.info[key]
      return cmd && cmd.value !== null && cmd.value !== undefined ? String(cmd.value) : ''
    }

    function fmt(value, decimals) {
      return value === null ? '--' : value.toFixed(decimals).replace('.', ',')
    }

    /* Valeur historisée cliquable ; une seule bulle (pas de bulle imbriquée) */
    function hist(w, key, html, label) {
      var cmd = w.data.info[key]
      if (!cmd || !cmd.history) return html
      return '<span class="history cursor' + (w.data.mobile ? ' cmd' : '') + '" data-type="info" data-cmd_id="' + cmd.id + '" title="' + esc(label ? label + ' · historique' : 'Historique') + '">' + html + '</span>'
    }

    function can(w, action) {
      return !!(w.data.actions && w.data.actions[action])
    }

    function modeButtons(w, list, current, busy) {
      var html = '<div class="itw-modes">'
      list.forEach(function (b) {
        if (!can(w, b[0])) return
        var on = current === b[1]
        html += '<button data-role="none" type="button" data-itw="mode" data-action="' + b[0] + '" data-label="' + b[2] + '"' + (on ? ' class="itw-on"' : '') + (busy || on ? ' disabled' : '') + '>' + b[2] + '</button>'
      })
      return html + '</div>'
    }

    function renderHome(w, busy) {
      var mode = text(w, 'therm_mode')
      var m = MODES[mode] || [mode || '--', IDLE]
      var html = '<div class="itw-top"><div class="itw-icon" style="background:' + m[1] + '"><i class="fas fa-home"></i></div><div class="itw-info">'
        + '<div class="itw-state">Maison : ' + esc(m[0]) + '</div>'
      // « Nuit -> 06:30 » : zone en cours et heure du prochain changement
      var next = text(w, 'getchauffe').split(' -> ')
      if (next.length == 2) html += '<span class="itw-badge">' + esc(next[0]) + ' jusqu\'à ' + esc(next[1]) + '</span>'
      html += '</div></div>'
      if (can(w, 'homemodehome') || can(w, 'homemodefrost') || can(w, 'homemodeaway')) {
        html += '<div class="itw-label">Mode de la maison</div>' + modeButtons(w, [['homemodehome', 'Home', 'Planning'], ['homemodefrost', 'Hors Gel', 'Hors gel'], ['homemodeaway', 'Absent', 'Absent']], mode, busy)
      }
      if (w.data.schedules && w.data.schedules.length) {
        var selected = text(w, 'getschedule')
        if (can(w, 'setschedule')) {
          html += '<div class="itw-label">Planning</div><select data-role="none" data-itw="schedule"' + (busy ? ' disabled' : '') + '>'
          w.data.schedules.forEach(function (s) {
            html += '<option value="' + esc(s.index) + '"' + (String(s.index) === selected ? ' selected' : '') + '>' + esc(s.name) + '</option>'
          })
          html += '</select>'
        } else {
          w.data.schedules.forEach(function (s) {
            if (String(s.index) === selected) html += '<div class="itw-label">Planning : ' + esc(s.name) + '</div>'
          })
        }
      }
      return html
    }

    function renderRoom(w, busy) {
      var mode = text(w, 'therm_setpoint_mode')
      var m = MODES[mode] || [mode || '--', IDLE]
      var target = w.target !== null ? w.target : num(w, 'therm_setpoint_temperature')
      var heating = mode !== 'Arreter' && mode !== 'Hors Gel' && target !== null && num(w, 'therm_measured_temperature') !== null && num(w, 'therm_measured_temperature') < target
      var html = '<div class="itw-top"><div class="itw-icon" style="background:' + (heating ? HEAT : IDLE) + '"><i class="fas fa-thermometer-half"></i></div><div class="itw-info">'
        + '<div class="itw-state">' + (heating ? 'Chauffe' : 'Pas de chauffe') + '</div>'
        + '<span class="itw-badge" style="background:' + m[1] + ';color:#fff">' + esc(m[0]) + (mode === 'Manuel' && text(w, 'therm_setpoint_end') ? ' jusqu\'à ' + esc(text(w, 'therm_setpoint_end')) : '') + '</span>'
      if (text(w, 'boost') === 'in-progress') html += '<span class="itw-badge" style="background:' + RED + ';color:#fff">Boost</span>'
      if (num(w, 'open_window') === 1) html += '<span class="itw-badge" style="background:' + BLUE + ';color:#fff"><i class="far fa-window-maximize"></i> Fenêtre ouverte</span>'
      html += '</div></div>'
      html += '<div class="itw-temp"><div class="itw-now">' + hist(w, 'therm_measured_temperature', fmt(num(w, 'therm_measured_temperature'), 1) + '<small>°C</small>', 'Température') + '</div>'
        + '<div class="itw-set"><div class="itw-caption">Consigne</div><div class="itw-set-row">'
      if (can(w, 'setconstemp')) html += '<button data-role="none" type="button" class="itw-round" data-itw="down"' + (busy || target === null || target <= MIN ? ' disabled' : '') + '>−</button>'
      html += '<span class="itw-set-value"' + (w.target !== null ? ' style="color:' + HEAT + '"' : '') + '>' + hist(w, 'therm_setpoint_temperature', fmt(target, 1) + ' °C', 'Consigne') + '</span>'
      if (can(w, 'setconstemp')) html += '<button data-role="none" type="button" class="itw-round" data-itw="up"' + (busy || target === null || target >= MAX ? ' disabled' : '') + '>+</button>'
      html += '</div></div></div>'
      if (can(w, 'roommodehome') || can(w, 'roommodefrost') || can(w, 'roommodeoff')) {
        html += '<div class="itw-label">Mode de la pièce</div>' + modeButtons(w, [['roommodehome', 'Home', 'Planning'], ['roommodefrost', 'Hors Gel', 'Hors gel'], ['roommodeoff', 'Arreter', 'Arrêt']], mode, busy)
      }
      var open = num(w, 'open_window') === 1
      if (w.data.info.open_window) {
        html += '<div class="itw-row"><i class="far fa-window-maximize"></i><span>' + (open ? 'Mode fenêtre ouverte' : 'Fenêtre fermée') + '</span>'
        var action = open ? 'windowsclose' : 'windowsopen'
        if (can(w, action)) html += '<button data-role="none" type="button" data-itw="window" data-action="' + action + '"' + (busy ? ' disabled' : '') + '>' + (open ? 'Reprendre' : 'Aérer') + '</button>'
        html += '</div>'
      }
      var energy = num(w, 'energy')
      if (energy !== null && energy > 0) html += '<div class="itw-row"><i class="fas fa-bolt"></i><span>Aujourd\'hui : ' + hist(w, 'energy', fmt(energy, 2) + ' kWh', 'Consommation') + '</span></div>'
      return html
    }

    function render(w) {
      var offline = num(w, 'online') === 0
      var busy = !!w.pending || offline
      var html = ''
      if (offline) html += '<span class="itw-alert"><i class="fas fa-unlink"></i> Cloud Intuis injoignable, dernières valeurs connues</span>'
      html += '<div' + (offline ? ' class="itw-off"' : '') + '>' + (w.data.type === 'home' ? renderHome(w, busy) : renderRoom(w, busy))
      html += '<div class="itw-msg' + (w.error ? ' itw-err' : '') + '">' + esc(w.message) + '</div></div>'
      w.root.innerHTML = html
    }

    function send(w, action, options, label) {
      w.pending = action
      w.message = 'Envoi…'
      w.error = false
      render(w)
      var params = {
        id: w.data.actions[action],
        notify: false,
        error: function (error) {
          w.pending = null
          w.target = null
          w.message = error && error.message ? String(error.message) : 'Ordre en échec'
          w.error = true
          render(w)
        },
        success: function () {
          w.pending = null
          w.target = null
          w.message = label + ' : fait'
          render(w)
        }
      }
      if (options) params.value = options
      jeedom.cmd.execute(params)
    }

    function onClick(w, el) {
      if (w.pending) return
      var what = el.getAttribute('data-itw')
      if (what == 'mode') return send(w, el.getAttribute('data-action'), null, 'Mode ' + el.getAttribute('data-label'))
      if (what == 'window') return send(w, el.getAttribute('data-action'), null, el.getAttribute('data-action') == 'windowsopen' ? 'Mode fenêtre ouverte' : 'Fin du mode fenêtre ouverte')
      if (what == 'up' || what == 'down') {
        var base = w.target !== null ? w.target : num(w, 'therm_setpoint_temperature')
        if (base === null) return
        // Plusieurs appuis rapides : un seul ordre, avec la valeur finale
        w.target = Math.max(MIN, Math.min(MAX, Math.round((base + (what == 'up' ? 0.5 : -0.5)) * 2) / 2))
        w.message = 'Consigne ' + fmt(w.target, 1) + ' °C dans un instant…'
        w.error = false
        clearTimeout(w.debounce)
        w.debounce = setTimeout(function () {
          send(w, 'setconstemp', { slider: w.target }, 'Consigne ' + fmt(w.target, 1) + ' °C')
        }, DEBOUNCE)
        return render(w)
      }
    }

    function onUpdate(_options) {
      (index[_options.cmd_id] || []).forEach(function (ref) {
        var w = widgets[ref[0]]
        if (!w || !document.body.contains(w.root)) {
          delete widgets[ref[0]]
          return
        }
        w.data.info[ref[1]].value = _options.value
        clearTimeout(w.timer)
        w.timer = setTimeout(function () { render(w) }, 50)
      })
    }

    function init(_id, _data) {
      css()
      var root = document.getElementById(_id)
      if (!root) return
      var w = { id: _id, root: root, data: _data, timer: null, target: null, debounce: null, pending: null, message: '', error: false }
      widgets[_id] = w
      root.addEventListener('click', function (event) {
        var el = event.target.closest('button[data-itw]')
        if (!el || el.disabled) return
        event.stopPropagation()
        onClick(w, el)
      })
      root.addEventListener('change', function (event) {
        var el = event.target.closest('select[data-itw=schedule]')
        if (!el || w.pending) return
        send(w, 'setschedule', { select: el.value }, 'Planning ' + el.options[el.selectedIndex].textContent)
      })
      Object.keys(_data.info).forEach(function (key) {
        var cmdId = _data.info[key].id
        index[cmdId] = (index[cmdId] || []).filter(function (ref) { return widgets[ref[0]] })
        index[cmdId].push([_id, key])
        if (window.jeedom && jeedom.cmd && jeedom.cmd.addUpdateFunction) jeedom.cmd.addUpdateFunction(cmdId, onUpdate)
      })
      render(w)
    }

    return { init: init }
  })()
}
