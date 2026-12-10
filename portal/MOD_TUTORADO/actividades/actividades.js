/*=========================================================
    MOD_TUTORADO/actividades/actividades.js  ·  PAT del alumno

    Sin ventanas flotantes: los mensajes (errores y éxito) se muestran
    DENTRO de la tarjeta de cada actividad, en .evidencia-mensaje,
    o arriba de la lista (#mensajeActividades) si no cargan.
=========================================================*/

const EVIDENCIA_MAX = 2 * 1024 * 1024;

document.addEventListener("DOMContentLoaded", function () {
    cargarActividades();
});

/*=====================================
    MENSAJES EN LA PÁGINA
=====================================*/

function mensajeEn(donde, texto, tipo) {
    if (!donde) return;
    donde.innerHTML = "";
    if (!texto) return;

    const caja = document.createElement("div");
    caja.className = "sist-aviso sist-aviso--" + (tipo || "error");
    caja.setAttribute("role", tipo === "ok" ? "status" : "alert");

    const icono = document.createElement("span");
    icono.className = "sist-aviso__icono";
    icono.textContent = tipo === "ok" ? "✓" : "✗";

    const msg = document.createElement("div");
    msg.className = "sist-aviso__texto";
    msg.textContent = texto;

    const cerrar = document.createElement("button");
    cerrar.type = "button";
    cerrar.className = "sist-aviso__cerrar";
    cerrar.setAttribute("aria-label", "Cerrar aviso");
    cerrar.textContent = "×";
    cerrar.onclick = function () { donde.innerHTML = ""; };

    caja.append(icono, msg, cerrar);
    donde.appendChild(caja);

    const r = donde.getBoundingClientRect();
    if (r.top < 80 || r.bottom > window.innerHeight) {
        donde.scrollIntoView({ behavior: "smooth", block: "center" });
    }
}

/** Mensaje claro para cada respuesta del servidor */
function textoRespuesta(respuesta, data) {
    if (respuesta && respuesta.status === 403) {
        return "La sesión expiró o el archivo es demasiado grande. Recarga la página e inténtalo de nuevo.";
    }
    return {
        PESO: "El PDF supera el tamaño máximo permitido (2 MB).",
        FORMATO: "El archivo debe estar en formato PDF.",
        SIN_ARCHIVO: "Selecciona el archivo PDF de tu evidencia.",
        ERROR_ARCHIVO: "El archivo no se pudo procesar. Intenta con otro PDF."
    }[data] || "No se pudo enviar la evidencia. Inténtalo de nuevo.";
}

/*=====================================
    CARGAR ACTIVIDADES
    (al terminar, puede mostrar un mensaje en la tarjeta de una actividad)
=====================================*/

function cargarActividades(despues) {
    const contenedor = document.getElementById("contenedor-actividades");

    return fetch("obtener_actividades.php")
        .then(function (r) { return r.text(); })
        .then(function (data) {
            contenedor.innerHTML = data;
            mensajeEn(document.getElementById("mensajeActividades"), "");
            if (despues) despues();
        })
        .catch(function () {
            mensajeEn(document.getElementById("mensajeActividades"),
                "No fue posible cargar las actividades. Revisa tu conexión y recarga la página.", "error");
        });
}

function mensajeDeActividad(idActividad, texto, tipo) {
    const campo = document.querySelector('.form-evidencia input[name=id_actividad][value="' + idActividad + '"]');
    const form = campo ? campo.closest(".form-evidencia") : null;
    mensajeEn(form ? form.querySelector(".evidencia-mensaje") : document.getElementById("mensajeActividades"), texto, tipo);
}

/*=====================================
    QUITAR LA MARCA ROJA AL ELEGIR OTRO ARCHIVO
=====================================*/

document.addEventListener("change", function (e) {
    if (e.target.closest && e.target.closest(".form-evidencia") && e.target.name === "pdf") {
        e.target.classList.remove("campo-error");
        mensajeEn(e.target.closest(".form-evidencia").querySelector(".evidencia-mensaje"), "");
    }
});

/*=====================================
    SUBIR EVIDENCIA
=====================================*/

document.addEventListener("submit", function (e) {
    if (!e.target.classList.contains("form-evidencia")) return;
    e.preventDefault();

    const form = e.target;
    const campo = form.querySelector("input[name=pdf]");
    const donde = form.querySelector(".evidencia-mensaje");
    const archivo = campo.files[0];
    const idActividad = form.querySelector("input[name=id_actividad]").value;

    const error = function (texto) {
        campo.classList.add("campo-error");
        mensajeEn(donde, texto, "error");
        campo.focus();
    };

    if (!archivo) return error("Selecciona el archivo PDF de tu evidencia.");
    if (!/\.pdf$/i.test(archivo.name)) return error("Solo se permiten archivos PDF.");
    if (archivo.size > EVIDENCIA_MAX) return error("El archivo supera el tamaño máximo permitido (2 MB).");

    const boton = form.querySelector(".btn-subir");
    const textoBoton = boton.innerHTML;
    boton.disabled = true;
    boton.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Subiendo...';
    mensajeEn(donde, "");

    let respuesta;
    fetch("subir_evidencia.php", { method: "POST", body: new FormData(form) })
        .then(function (r) { respuesta = r; return r.text(); })
        .then(function (data) {
            data = data.trim();
            if (respuesta.ok && data === "OK") {
                /* La lista se recarga (para mostrar "Ya enviaste una evidencia") y el mensaje queda en su tarjeta */
                cargarActividades(function () {
                    mensajeDeActividad(idActividad, "Tu evidencia fue enviada correctamente.", "ok");
                });
            } else {
                boton.disabled = false;
                boton.innerHTML = textoBoton;
                error(textoRespuesta(respuesta, data));
            }
        })
        .catch(function () {
            boton.disabled = false;
            boton.innerHTML = textoBoton;
            mensajeEn(donde, "No se pudo enviar la evidencia: revisa tu conexión e inténtalo de nuevo.", "error");
        });
});
