// Bandeja del chat para el personal. Todo el texto se pinta con textContent (nunca innerHTML).
(function () {
    var raiz = document.getElementById("chat-personal");
    var api = raiz.getAttribute("data-api");
    var csrf = raiz.getAttribute("data-csrf");
    var cliente = raiz.getAttribute("data-cliente");
    var lectura = raiz.getAttribute("data-lectura") === "1";
    var bandeja = document.getElementById("bandeja");
    var mensajes = document.getElementById("mensajes");
    var titulo = document.getElementById("titulo-conv");
    var aviso = document.getElementById("aviso");
    var form = document.getElementById("form-responder");
    var actual = 0;
    var ultimoId = 0;
    var estadoActual = "";

    function url(accion, extra) {
        return api + "?accion=" + accion + "&cliente=" + encodeURIComponent(cliente) + (extra || "");
    }

    function pedirJson(u) {
        return fetch(u, { credentials: "same-origin", cache: "no-store" })
            .then(function (r) { return r.ok ? r.json() : null; })
            .catch(function () { return null; });
    }

    function cargarBandeja() {
        return pedirJson(url("bandeja")).then(function (d) {
            if (!d) { return; }
            bandeja.textContent = "";
            d.conversaciones.forEach(function (c) {
                var item = document.createElement("button");
                item.type = "button";
                item.className = "list-group-item list-group-item-action" + (String(c.id) === String(actual) ? " active" : "");
                var nombre = document.createElement("strong");
                nombre.textContent = "#" + c.id + " " + (c.nombre_visitante || "Visitante") + (c.estado === "cerrada" ? " (cerrada)" : "");
                var previa = document.createElement("div");
                previa.className = "small";
                previa.textContent = (c.ultimo_autor === "visitante" ? "Visitante: " : "Personal: ") + (c.vista_previa || "");
                var hora = document.createElement("div");
                hora.className = "small";
                hora.textContent = c.ultimo_mensaje_en;
                item.appendChild(nombre);
                item.appendChild(previa);
                item.appendChild(hora);
                item.addEventListener("click", function () { abrir(c.id, c.nombre_visitante); });
                bandeja.appendChild(item);
            });
        });
    }

    function pintar(m) {
        var fila = document.createElement("div");
        fila.className = "mb-2 " + (m.autor === "personal" ? "text-right text-end" : "text-left text-start");
        var quien = document.createElement("div");
        quien.className = "text-muted small";
        quien.textContent = (m.autor === "personal" ? (m.usuario || "Personal") : "Visitante") + " - " + m.creado_en;
        var burbuja = document.createElement("span");
        burbuja.className = "d-inline-block px-3 py-2 rounded";
        burbuja.style.whiteSpace = "pre-wrap";
        burbuja.style.background = m.autor === "personal" ? "#e4ffcc" : "#f1eae0";
        burbuja.textContent = m.texto;
        fila.appendChild(quien);
        fila.appendChild(burbuja);
        mensajes.appendChild(fila);
    }

    function cargarMensajes() {
        if (!actual) { return Promise.resolve(); }
        return pedirJson(url("mensajes", "&conversacion_id=" + encodeURIComponent(actual) + "&despues=" + ultimoId)).then(function (d) {
            if (!d) { return; }
            d.mensajes.forEach(function (m) {
                if (m.id > ultimoId) { ultimoId = m.id; pintar(m); }
            });
            if (d.mensajes.length) { mensajes.scrollTop = mensajes.scrollHeight; }
            estadoActual = d.estado;
            aviso.textContent = d.estado === "cerrada" ? "Conversacion cerrada." : "";
            if (form) { form.style.display = d.estado === "abierta" ? "" : "none"; }
        });
    }

    function abrir(id, nombre) {
        actual = id;
        ultimoId = 0;
        mensajes.textContent = "";
        titulo.textContent = "Conversacion #" + id + " - " + (nombre || "Visitante");
        cargarMensajes();
        cargarBandeja();
    }

    function enviar(datos) {
        var cuerpo = new URLSearchParams();
        cuerpo.set("csrf_token", csrf);
        cuerpo.set("cliente", cliente);
        cuerpo.set("conversacion_id", actual);
        Object.keys(datos).forEach(function (k) { cuerpo.set(k, datos[k]); });
        return fetch(api, { method: "POST", credentials: "same-origin", body: cuerpo })
            .then(function (r) { return r.ok ? r.json() : r.text().then(function (t) { throw new Error(t); }); });
    }

    if (form && !lectura) {
        form.addEventListener("submit", function (e) {
            e.preventDefault();
            var campo = document.getElementById("respuesta");
            enviar({ accion: "responder", texto: campo.value })
                .then(function () { campo.value = ""; return cargarMensajes(); })
                .then(cargarBandeja)
                .catch(function () { aviso.textContent = "No se pudo enviar la respuesta."; });
        });
        document.getElementById("cerrar").addEventListener("click", function () {
            enviar({ accion: "cerrar" }).then(function () { return cargarMensajes(); }).then(cargarBandeja)
                .catch(function () { aviso.textContent = "No se pudo cerrar."; });
        });
    }

    // El personal consulta cada 10 s.
    cargarBandeja();
    setInterval(function () { cargarBandeja(); cargarMensajes(); }, 10000);
})();
