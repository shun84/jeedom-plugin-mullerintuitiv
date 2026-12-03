jeedomUtils.datePickerInit()

document.getElementById('bt_validChangeDate').addEventListener('click', function () {
    jeedom.history.chart = []
    displayMullerintuitiv(
        object_id,
        document.getElementById('in_startDate').value,
        document.getElementById('in_endDate').value
    )
})

displayMullerintuitiv(object_id, '', '')

function displayMullerintuitiv(object_id, _dateStart, _dateEnd) {
    domUtils.ajax({
        type: "POST",
        url: "plugins/mullerintuitiv/core/ajax/mullerintuitiv.ajax.php",
        data: {
            action: 'getMullerintuitiv',
            object_id: object_id,
            version: 'dashboard',
            dateStart: _dateStart,
            dateEnd: _dateEnd,
        },
        global: true,
        dataType: 'json',
        error: function (error) {
            jeedomUtils.showAlert({
                message: error.message,
                level: 'danger'
            })
        },
        success: function (data) {
            if (data.state !== 'ok') {
                jeedomUtils.showAlert({
                    message: data.result,
                    level: 'danger'
                })
                return
            }
            let icon = ''
            if (isset(data.result.object.display) && isset(data.result.object.display.icon)) {
                icon = data.result.object.display.icon
            }
            let title = document.getElementById('mullerintuitivname')
            title.innerHTML = icon + ' '
            title.appendChild(document.createTextNode(data.result.object.name))

            // Tous les widgets de l'objet (html() de Jeedom exécute leur script d'initialisation)
            let widgets = document.getElementById('mullerintuitivequipement')
            widgets.empty()
            let series = { day: [], week: [], month: [] }
            let errors = []
            let hasData = false
            for (let entry of data.result.eqLogics || []) {
                let box = document.createElement('div')
                box.style.marginBottom = '10px'
                widgets.appendChild(box)
                box.html(entry.html)
                // Dans le panneau, le widget prend la largeur de la colonne et la hauteur de son contenu
                // (la taille réglée pour le dashboard le coupait) ; le dashboard n'est pas modifié
                let tile = box.querySelector('.eqLogic-widget')
                if (tile) {
                    tile.style.width = '100%'
                    tile.style.height = 'auto'
                    tile.style.minHeight = '0'
                    tile.style.position = 'relative'
                    tile.style.left = 'auto'
                    tile.style.top = 'auto'
                }
                if (entry.error) {
                    errors.push(entry.eqLogic.name + ' : ' + entry.error)
                }
                for (let scale of ['day', 'week', 'month']) {
                    let points = (entry.measures && entry.measures[scale]) || []
                    if (points.length) hasData = true
                    series[scale].push({ name: entry.eqLogic.name, data: points })
                }
            }
            if (errors.length) {
                jeedomUtils.showAlert({ message: errors.join('<br>'), level: 'warning' })
            }
            if (!hasData) {
                for (let id of ['mullerintuitivday', 'mullerintuitivweek', 'mullerintuitivmonth']) {
                    document.getElementById(id).innerHTML = ''
                }
                document.getElementById('mullerintuitivday').innerHTML = '<div class="alert alert-info">{{Aucune consommation remontée par Intuis sur cette période.}}</div>'
                return
            }
            drawSimpleGraph('mullerintuitivday', series.day, 'jour')
            drawSimpleGraph('mullerintuitivweek', series.week, 'semaine')
            drawSimpleGraph('mullerintuitivmonth', series.month, 'mois')
        }
    })
}

// En-tête de la bulle selon l'échelle des barres
const HEADERS = {
    jour: '%A %e %B %Y',
    semaine: 'Semaine du %e %B %Y',
    mois: '%B %Y'
}

function drawSimpleGraph(_el, _serie, _type) {
    new Highcharts.stockChart({
        chart: {
            renderTo: _el,
            type: 'column'
        },
        title: {
            text: 'Consommation par ' + _type
        },
        // Une seule bulle en français pour toutes les séries de la barre
        tooltip: {
            split: false,
            shared: true,
            headerFormat: '<b>{point.key}</b><br/>',
            xDateFormat: HEADERS[_type],
            pointFormat: '<span style="color:{series.color}">●</span> {series.name} : {point.y} kWh<br/>',
            valueDecimals: 2
        },
        plotOptions: {
            series: {
                // Chaque barre est un vrai jour, une vraie semaine ou un vrai mois
                // (sinon Highcharts regroupe les points et affiche « Week from … »)
                dataGrouping: {
                    enabled: false
                }
            }
        },
        legend: {
            enabled: _serie.length > 1
        },
        scrollbar: {
            enabled: false
        },
        navigator: {
            enabled: false
        },
        rangeSelector: {
            enabled: false
        },
        series: _serie
    })
}
