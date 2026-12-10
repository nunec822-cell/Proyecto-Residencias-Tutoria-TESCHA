/*=========================================================
    MOD_TUTOR/actividades/actividades.js  ·  PAT del tutor

    Sin ventanas flotantes: todos los mensajes (errores, avisos y
    confirmaciones) se muestran DENTRO de la página:
      - #mensajePat    arriba del formulario "Nueva actividad"
      - #mensajeLista  arriba de "Actividades publicadas"
=========================================================*/

const PAT_MAX_PDF = 10 * 1024 * 1024;
const PAT_MAX_IMG = 10 * 1024 * 1024;

document.addEventListener("DOMContentLoaded", function () {
    cargarGrupos();
});

/*=====================================
    MENSAJES EN LA PÁGINA
=====================================*/

function mensajePat(dondeId, texto, tipo) {
    const donde = document.getElementById(dondeId);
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

    if (tipo === "ok") {
        setTimeout(function () { if (donde.contains(caja)) caja.remove(); }, 8000);
    }
}

/** Respuesta del servidor -> texto claro (nunca HTML ni mensajes técnicos) */
function textoRespuesta(respuesta, texto, porDefecto) {
    texto = (texto || "").trim();
    if (respuesta && respuesta.status === 403) {
        return "La sesión del formulario expiró o el archivo es demasiado grande. Recarga la página e inténtalo de nuevo.";
    }
    if (texto === "" || texto === "ERROR" || texto.startsWith("<") || texto.length > 300) {
        return porDefecto;
    }
    return texto;
}

/*=====================================
    CARGAR GRUPOS
=====================================*/

function cargarGrupos() {
    return fetch("obtener_grupos.php")
        .then(function (r) { return r.text(); })
        .then(function (data) {
            /* El mismo listado para el formulario y para la lista de actividades */
            const formGrupo = document.getElementById("grupo");
            const listaGrupo = document.getElementById("grupoLista");
            const antes = listaGrupo ? listaGrupo.value : "";
            formGrupo.innerHTML = data;
            if (listaGrupo) listaGrupo.innerHTML = data;

            /* Si solo tiene un grupo, se elige solo y se muestran sus actividades */
            const grupos = Array.from(formGrupo.options).filter(function (o) { return o.value !== ""; });
            const elegido = antes || (grupos.length === 1 ? grupos[0].value : "");
            if (elegido) elegirGrupo(elegido);
        })
        .catch(function () {
            mensajePat("mensajePat", "No se pudieron cargar tus grupos. Revisa tu conexión y recarga la página.", "error");
        });
}

/*=====================================
    CAMBIO DE GRUPO
=====================================*/

/** Pone el mismo grupo en los dos selectores y carga sus actividades */
function elegirGrupo(grupo, conservarMensaje) {
    ["grupo", "grupoLista"].forEach(function (id) {
        const sel = document.getElementById(id);
        if (sel) sel.value = grupo;
    });
    cargarActividades(grupo, conservarMensaje);
}

document.addEventListener("change", function (e) {
    if (e.target.id === "grupo" || e.target.id === "grupoLista") {
        e.target.classList.remove("campo-error");
        elegirGrupo(e.target.value);
    }
});

/*=====================================
    CARGAR ACTIVIDADES
=====================================*/

/* Solo se muestra la respuesta de la ÚLTIMA petición (si llegan desordenadas, las viejas se ignoran) */
let patPeticion = 0;

function cargarActividades(grupo, conservarMensaje) {
    const miPeticion = ++patPeticion;
    const contenedor = document.getElementById("contenedor-actividades");
    if (!conservarMensaje) mensajePat("mensajeLista", "");

    if (grupo === "") {
        contenedor.innerHTML =
            '<div class="mensaje-inicial">Seleccione un grupo para visualizar las actividades publicadas.</div>';
        return;
    }

    fetch("obtener_actividades.php?grupo=" + encodeURIComponent(grupo))
        .then(function (r) { return r.text(); })
        .then(function (data) { if (miPeticion === patPeticion) contenedor.innerHTML = data; })
        .catch(function () {
            if (miPeticion !== patPeticion) return;
            mensajePat("mensajeLista", "No se pudieron cargar las actividades. Revisa tu conexión e inténtalo de nuevo.", "error");
        });
}

/*=====================================
    VALIDAR ANTES DE ENVIAR (en la página, sin burbujas del navegador)
=====================================*/

function validarActividad(form) {
    const errores = [];
    const marcar = function (campo, mensaje) {
        if (campo) campo.classList.add("campo-error");
        errores.push(mensaje);
    };

    form.querySelectorAll(".campo-error").forEach(function (c) { c.classList.remove("campo-error"); });

    const grupo = form.querySelector("[name=grupo]");
    const titulo = form.querySelector("[name=titulo]");
    const descripcion = form.querySelector("[name=descripcion]");
    const link = form.querySelector("[name=link]");
    const pdf = form.querySelector("[name=pdf]");

    if (!grupo.value) marcar(grupo, "Selecciona el grupo.");
    if (!titulo.value.trim()) marcar(titulo, "Escribe el título.");
    if (!descripcion.value.trim()) marcar(descripcion, "Escribe la descripción.");

    if (link.value.trim() !== "" && !/^https?:\/\/\S+$/i.test(link.value.trim())) {
        marcar(link, "El enlace debe empezar con http:// o https://");
    }

    if (pdf.files.length) {
        const f = pdf.files[0];
        if (!/\.pdf$/i.test(f.name)) marcar(pdf, "El documento debe ser PDF.");
        else if (f.size > PAT_MAX_PDF) marcar(pdf, "El PDF supera los 10 MB.");
    }

    ["imagen1", "imagen2", "imagen3"].forEach(function (n, i) {
        const campo = form.querySelector("[name=" + n + "]");
        if (!campo.files.length) return;
        const f = campo.files[0];
        if (!/\.(jpe?g|png|webp)$/i.test(f.name)) marcar(campo, "La imagen " + (i + 1) + " debe ser JPG, PNG o WEBP.");
        else if (f.size > PAT_MAX_IMG) marcar(campo, "La imagen " + (i + 1) + " supera los 10 MB.");
    });

    return errores;
}

document.addEventListener("input", function (e) {
    if (e.target.closest && e.target.closest("#formActividad")) e.target.classList.remove("campo-error");
});

/*=====================================
    GUARDAR ACTIVIDAD
=====================================*/

document.addEventListener("submit", function (e) {
    if (e.target.id !== "formActividad") return;
    e.preventDefault();

    const form = e.target;
    const errores = validarActividad(form);

    if (errores.length) {
        mensajePat("mensajePat", "Revisa lo siguiente:\n• " + errores.join("\n• "), "error");
        const primero = form.querySelector(".campo-error");
        if (primero) primero.focus();
        return;
    }

    const boton = form.querySelector("[type=submit]");
    const textoBoton = boton.innerHTML;
    boton.disabled = true;
    boton.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Publicando...';
    mensajePat("mensajePat", "");

    let respuesta;
    fetch("guardar_actividad.php", { method: "POST", body: new FormData(form) })
        .then(function (r) { respuesta = r; return r.text(); })
        .then(function (data) {
            if (respuesta.ok && data.trim() === "OK") {
                const grupo = form.querySelector("[name=grupo]").value;
                form.reset();
                mensajePat("mensajePat", "Actividad publicada correctamente.", "ok");
                elegirGrupo(grupo);   /* la lista muestra el grupo donde se publicó */
            } else {
                mensajePat("mensajePat", textoRespuesta(respuesta, data, "No se pudo publicar la actividad. Inténtalo de nuevo."), "error");
            }
        })
        .catch(function () {
            mensajePat("mensajePat", "No se pudo publicar la actividad: revisa tu conexión e inténtalo de nuevo.", "error");
        })
        .finally(function () {
            boton.disabled = false;
            boton.innerHTML = textoBoton;
        });
});

/*=====================================
    DESACTIVAR / ACTIVAR ACTIVIDAD
    Nunca se borra nada: desactivada, los tutorados dejan de verla;
    se puede volver a activar. Como se puede deshacer, no pide confirmación.
=====================================*/

document.addEventListener("click", function (e) {
    const t = e.target.closest ? e.target : e.target.parentElement;
    const btn = t.closest(".btn-estado");
    if (!btn) return;
    e.preventDefault();

    const accion = btn.dataset.accion;
    const textoBoton = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> ' + (accion === "activar" ? "Activando..." : "Desactivando...");

    let respuesta;
    fetch("cambiar_estado.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: "id_actividad=" + encodeURIComponent(btn.dataset.id) + "&accion=" + encodeURIComponent(accion)
    })
        .then(function (r) { respuesta = r; return r.text(); })
        .then(function (data) {
            if (respuesta.ok && data.trim() === "OK") {
                mensajePat("mensajeLista", accion === "activar"
                    ? "Actividad activada: tus tutorados ya la pueden ver otra vez."
                    : "Actividad desactivada: tus tutorados ya no la ven. No se borró nada; puedes activarla de nuevo cuando quieras.", "ok");
                cargarActividades(document.getElementById("grupoLista").value, true);
            } else {
                btn.disabled = false;
                btn.innerHTML = textoBoton;
                mensajePat("mensajeLista", textoRespuesta(respuesta, data, "No se pudo cambiar el estado de la actividad."), "error");
            }
        })
        .catch(function () {
            btn.disabled = false;
            btn.innerHTML = textoBoton;
            mensajePat("mensajeLista", "No se pudo cambiar el estado de la actividad: revisa tu conexión.", "error");
        });
});
