/*=========================================================
    AVISOS EN PANTALLA (sin ventanas flotantes)

    Los mensajes de error y de éxito se muestran DENTRO de la página:
    junto al formulario o sección donde se hizo la acción, o arriba del
    contenido. Se cargan desde includes_pit/csrf.php (todas las pantallas).

      sistAviso('No se pudo guardar.', 'error');   // 'error' | 'ok' | 'aviso'
      alert('...')  -> también se muestra en la página (se reemplaza)

    Si justo después del mensaje la página se recarga o cambia, el
    mensaje se vuelve a mostrar en la página nueva (sessionStorage).
    Las confirmaciones (confirm) NO cambian: piden una decisión.
=========================================================*/
(function () {
    if (window.sistAviso) return;

    var CLAVE = 'sistAvisoPendiente';
    var VIGENCIA = 6000;   /* ms máximos que puede tardar en cargar la página siguiente */
    var SALTO = 1500;      /* solo si la página cambia ENSEGUIDA del aviso (redirección / recarga del código) */
    var ultimoAviso = 0;

    function tipoDe(texto) {
        return /correctamente|exitosamente|fue enviada|fue registrad|fue finalizad|¡listo!/i.test(texto) ? 'ok' : 'error';
    }

    /* ¿Está dentro del menú o la barra superior? (ahí no va el aviso) */
    function enMenu(el) {
        return !!(el.closest && el.closest('header, aside, nav, .topbar-docente, [class*="sidebar"], [class*="topbar"]'));
    }

    function visible(el) {
        return !!(el && (el.offsetWidth || el.offsetHeight || el.getClientRects().length));
    }

    /* Dónde poner el aviso: junto a lo que la persona estaba usando, o arriba del contenido */
    function destino() {
        var a = document.activeElement;
        if (a && a !== document.body && !enMenu(a) && visible(a)) {
            var form = a.closest('form');
            if (form && visible(form)) return { el: form, pos: 'beforebegin' };
            var caja = a.closest('section, [class*="card"], [class*="formulario"], [class*="contenedor"], [class*="modal-cita"], [class*="modal-contenido"]');
            if (caja && visible(caja)) return { el: caja, pos: 'afterbegin' };
        }
        var candidatos = document.querySelectorAll('.as-contenedor, main, [class*="contenedor"], .contenido, .main-content, section');
        for (var i = 0; i < candidatos.length; i++) {
            if (!enMenu(candidatos[i]) && visible(candidatos[i])) return { el: candidatos[i], pos: 'afterbegin' };
        }
        return { el: document.body, pos: 'afterbegin' };
    }

    function mostrar(texto, tipo, guardar) {
        texto = String(texto == null ? '' : texto).trim();
        if (texto === '') return;
        tipo = tipo || tipoDe(texto);

        if (!document.body) {
            document.addEventListener('DOMContentLoaded', function () { mostrar(texto, tipo, guardar); });
            return;
        }

        /* Un solo aviso a la vez */
        var previos = document.querySelectorAll('.sist-aviso');
        for (var i = 0; i < previos.length; i++) previos[i].remove();

        var caja = document.createElement('div');
        caja.className = 'sist-aviso sist-aviso--' + tipo;
        caja.setAttribute('role', tipo === 'error' ? 'alert' : 'status');

        var icono = document.createElement('span');
        icono.className = 'sist-aviso__icono';
        icono.textContent = tipo === 'ok' ? '✓' : (tipo === 'aviso' ? '!' : '✗');

        var msg = document.createElement('div');
        msg.className = 'sist-aviso__texto';
        msg.textContent = texto;   /* textContent: nunca interpreta HTML */

        var cerrar = document.createElement('button');
        cerrar.type = 'button';
        cerrar.className = 'sist-aviso__cerrar';
        cerrar.setAttribute('aria-label', 'Cerrar aviso');
        cerrar.textContent = '×';
        cerrar.onclick = function () { caja.remove(); };

        caja.appendChild(icono);
        caja.appendChild(msg);
        caja.appendChild(cerrar);

        var d = destino();
        d.el.insertAdjacentElement(d.pos, caja);

        try { caja.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) { caja.scrollIntoView(); }

        /* Los de éxito se van solos; los errores se quedan hasta cerrarlos */
        if (tipo === 'ok') {
            setTimeout(function () { caja.classList.add('sist-aviso--saliendo'); setTimeout(function () { caja.remove(); }, 400); }, 8000);
        }

        if (guardar !== false) {
            ultimoAviso = Date.now();
            try {
                sessionStorage.setItem(CLAVE, JSON.stringify({ m: texto, t: tipo, ts: Date.now() }));
                setTimeout(function () {
                    try {
                        var g = JSON.parse(sessionStorage.getItem(CLAVE) || 'null');
                        if (g && g.m === texto) sessionStorage.removeItem(CLAVE);
                    } catch (e) {}
                }, VIGENCIA);
            } catch (e) {}
        }
    }

    window.sistAviso = function (texto, tipo) { mostrar(texto, tipo, true); };

    /* Si la persona cambia de pantalla por su cuenta (no justo después del aviso), el aviso no la sigue */
    window.addEventListener('pagehide', function () {
        if (Date.now() - ultimoAviso > SALTO) {
            try { sessionStorage.removeItem(CLAVE); } catch (e) {}
        }
    });

    /* Todos los alert() del sistema pasan a ser avisos en la página */
    window.alert = function (texto) { mostrar(texto, null, true); };

    /* Aviso que venía de la página anterior (se mostró justo antes de recargar o redirigir) */
    function pendiente() {
        try {
            var g = JSON.parse(sessionStorage.getItem(CLAVE) || 'null');
            sessionStorage.removeItem(CLAVE);
            if (g && Date.now() - g.ts < VIGENCIA) mostrar(g.m, g.t, false);
        } catch (e) {}
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', pendiente);
    } else {
        pendiente();
    }
})();
