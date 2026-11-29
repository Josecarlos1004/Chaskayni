document.addEventListener('DOMContentLoaded', () => {
    const pagina = document.querySelector('[data-consulta-clima]');
    if (!pagina) return;

    const selector = pagina.querySelector('[data-comunidad]');
    const botonGps = pagina.querySelector('[data-gps]');
    const botonConsultar = pagina.querySelector('[data-consultar]');
    const estado = pagina.querySelector('[data-estado]');
    const mapaElemento = pagina.querySelector('[data-mapa]');
    const resultado = pagina.querySelector('[data-resultado]');
    const propuestaLatitud = pagina.querySelector('[data-propuesta-latitud]');
    const propuestaLongitud = pagina.querySelector('[data-propuesta-longitud]');
    const estadoPropuesta = pagina.querySelector('[data-propuesta-ubicacion]');
    let mapa;
    let marcador;
    let puntoSeleccionado = null;
    let solicitud;

    const actualizarPunto = (latitud, longitud, zoom = 13) => {
        puntoSeleccionado = { latitud: Number(latitud), longitud: Number(longitud) };
        if (mapa && window.L) {
            if (marcador) mapa.removeLayer(marcador);
            marcador = L.marker([puntoSeleccionado.latitud, puntoSeleccionado.longitud]).addTo(mapa);
            mapa.setView([puntoSeleccionado.latitud, puntoSeleccionado.longitud], zoom);
        }
        botonConsultar.disabled = false;
    };

    if (window.L) {
        mapa = L.map(mapaElemento).setView([-13.532, -71.967], 10);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap',
        }).addTo(mapa);
        mapa.on('click', (evento) => {
            selector.value = '';
            actualizarPunto(evento.latlng.lat, evento.latlng.lng);
            propuestaLatitud.value = evento.latlng.lat.toFixed(7);
            propuestaLongitud.value = evento.latlng.lng.toFixed(7);
            estadoPropuesta.textContent = 'Coordenadas aproximadas incluidas en la propuesta.';
            estado.textContent = 'Punto seleccionado. Pulsa “Consultar pronóstico” para ver la estimación.';
        });
    } else {
        mapaElemento.textContent = 'No se pudo cargar el mapa. Puedes elegir una comunidad o usar GPS.';
    }

    selector.addEventListener('change', () => {
        const opcion = selector.selectedOptions[0];
        if (!selector.value) {
            puntoSeleccionado = null;
            botonConsultar.disabled = true;
            if (marcador && mapa) mapa.removeLayer(marcador);
            marcador = null;
            estado.textContent = 'Elige una comunidad, marca un punto del mapa o comparte tu ubicación.';
            return;
        }
        propuestaLatitud.value = '';
        propuestaLongitud.value = '';
        estadoPropuesta.textContent = 'Ubicación opcional. Marca el centro aproximado en el mapa para incluir coordenadas.';
        actualizarPunto(opcion.dataset.latitud, opcion.dataset.longitud);
        estado.textContent = 'Comunidad seleccionada: ' + opcion.textContent.trim() + '. Consulta cuando quieras.';
    });

    const formato = (valor, sufijo = '°C') => valor === null || valor === undefined ? '—' : String(valor) + ' ' + sufijo;
    const descripcion = (codigo) => {
        if ([0].includes(Number(codigo))) return ['Despejado', '☀️'];
        if ([1, 2].includes(Number(codigo))) return ['Parcialmente nublado', '🌤️'];
        if ([3].includes(Number(codigo))) return ['Nublado', '☁️'];
        if ([45, 48].includes(Number(codigo))) return ['Neblina', '🌫️'];
        if ([51, 53, 55, 56, 57, 61, 63, 65, 66, 67, 80, 81, 82].includes(Number(codigo))) return ['Lluvia o llovizna', '🌧️'];
        if ([71, 73, 75, 77, 85, 86].includes(Number(codigo))) return ['Nieve', '🌨️'];
        if ([95, 96, 99].includes(Number(codigo))) return ['Tormenta', '⛈️'];
        return ['Condición variable', '☁️'];
    };

    const pintarPronostico = (datos) => {
        const [texto, icono] = descripcion(datos.codigo_tiempo);
        pagina.querySelector('[data-ubicacion]').textContent = datos.ubicacion || 'Ubicación seleccionada';
        pagina.querySelector('[data-actualizado]').textContent = datos.actualizado_en || '—';
        pagina.querySelector('[data-icono]').textContent = icono;
        pagina.querySelector('[data-temperatura]').textContent = formato(datos.temperatura_actual);
        pagina.querySelector('[data-descripcion]').textContent = texto;
        pagina.querySelector('[data-sensacion]').textContent = formato(datos.sensacion_termica);
        pagina.querySelector('[data-maxima]').textContent = formato(datos.maxima_hoy);
        pagina.querySelector('[data-minima]').textContent = formato(datos.minima_hoy);
        pagina.querySelector('[data-minima-24]').textContent = formato(datos.minima_24h);
        pagina.querySelector('[data-hora-minima]').textContent = datos.hora_minima || '—';
        pagina.querySelector('[data-humedad]').textContent = formato(datos.humedad, '%');
        pagina.querySelector('[data-viento]').textContent = formato(datos.viento_kmh, 'km/h');

        const horario = pagina.querySelector('[data-horario]');
        horario.replaceChildren();
        (datos.horario || []).forEach((item) => {
            const tarjeta = document.createElement('div');
            tarjeta.className = 'pronostico-hora';
            const hora = document.createElement('span');
            hora.className = 'pronostico-hora-tiempo';
            hora.textContent = item.hora;
            const temperatura = document.createElement('strong');
            temperatura.textContent = formato(item.temperatura);
            const lluvia = document.createElement('small');
            lluvia.textContent = item.probabilidad_lluvia === null ? 'Lluvia: —' : 'Lluvia: ' + item.probabilidad_lluvia + '%';
            tarjeta.append(hora, temperatura, lluvia);
            horario.append(tarjeta);
        });

        const interpretacion = pagina.querySelector('[data-interpretacion]');
        interpretacion.textContent = Number(datos.minima_24h) < 0
            ? 'La estimación prevé temperaturas bajo cero en las próximas 24 horas. Consulta Alertas para verificar si existe un aviso oficial.'
            : 'La estimación no prevé temperaturas bajo cero en las próximas 24 horas. Revisa Alertas para consultar los avisos oficiales.';
        resultado.hidden = false;
    };

    const consultar = async () => {
        if (!puntoSeleccionado) return;
        solicitud?.abort();
        solicitud = new AbortController();
        botonConsultar.disabled = true;
        const textoOriginal = botonConsultar.textContent;
        botonConsultar.textContent = 'Consultando…';
        estado.classList.remove('es-error');
        estado.textContent = 'Consultando el servicio meteorológico…';
        resultado.hidden = true;

        try {
            let url;
            if (selector.value) {
                url = new URL(pagina.dataset.urlComunidad.replace('__ID__', encodeURIComponent(selector.value)), window.location.origin);
            } else {
                url = new URL(pagina.dataset.urlUbicacion, window.location.origin);
                url.searchParams.set('latitud', puntoSeleccionado.latitud);
                url.searchParams.set('longitud', puntoSeleccionado.longitud);
            }
            const respuesta = await fetch(url, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: solicitud.signal,
            });
            const datos = await respuesta.json();
            if (!respuesta.ok) throw new Error(datos.mensaje || datos.message || 'No se pudo consultar el pronóstico.');
            pintarPronostico(datos);
            estado.textContent = 'Pronóstico actualizado. Esta consulta no publica alertas.';
        } catch (error) {
            if (error.name !== 'AbortError') {
                estado.classList.add('es-error');
                estado.textContent = error.message || 'No se pudo consultar el pronóstico. Inténtalo más tarde.';
            }
        } finally {
            botonConsultar.disabled = false;
            botonConsultar.textContent = textoOriginal;
        }
    };

    botonConsultar.addEventListener('click', consultar);
    botonGps.addEventListener('click', () => {
        if (!navigator.geolocation) {
            estado.classList.add('es-error');
            estado.textContent = 'Este navegador no permite obtener la ubicación GPS. Selecciona una comunidad o marca el mapa.';
            return;
        }
        botonGps.disabled = true;
        estado.classList.remove('es-error');
        estado.textContent = 'Esperando autorización de ubicación…';
        navigator.geolocation.getCurrentPosition(
            (posicion) => {
                selector.value = '';
                actualizarPunto(posicion.coords.latitude, posicion.coords.longitude);
                propuestaLatitud.value = posicion.coords.latitude.toFixed(7);
                propuestaLongitud.value = posicion.coords.longitude.toFixed(7);
                estadoPropuesta.textContent = 'Coordenadas GPS incluidas en la propuesta.';
                estado.textContent = 'Ubicación recibida (precisión aproximada ±' + Math.round(posicion.coords.accuracy) + ' m).';
                botonGps.disabled = false;
                consultar();
            },
            (error) => {
                const mensajes = {
                    1: 'No se autorizó el acceso a ubicación. Puedes seleccionar una comunidad o marcar el mapa.',
                    2: 'No se pudo determinar tu ubicación. Puedes marcar el mapa.',
                    3: 'La ubicación tardó demasiado. Inténtalo nuevamente.',
                };
                estado.classList.add('es-error');
                estado.textContent = mensajes[error.code] || 'No se pudo obtener la ubicación.';
                botonGps.disabled = false;
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
        );
    });
});
