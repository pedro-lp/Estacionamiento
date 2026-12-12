// Chat de ayuda del visitante. Todo el texto se pinta con textContent (nunca innerHTML).
(function () {
    var form = document.getElementById("chat-form");
    var lista = document.getElementById("chat-mensajes");
    var estado = document.getElementById("chat-estado");
    var api = form.getAttribute("data-api");
    var ultimoId = 0;
    var cerrada = false;
    var temporizador = null;

    function pintar(m) {
        var fila = document.createElement("div");
        fila.className = "mb-2 " + (m.autor === "visitante" ? "text-right text-end" : "text-left text-start");
        var burbuja = document.createElement("span");
        burbuja.className = "d-inline-block px-3 py-2 rounded";
        burbuja.style.whiteSpace = "pre-wrap";
        burbuja.style.background = m.autor === "visitante" ? "#e4ffcc" : "#f1eae0";
        burbuja.textContent = m.texto;
        var quien = document.createElement("div");
        quien.className = "text-muted small";
        quien.textContent = (m.autor === "visitante" ? "Tu" : "Atencion") + " - " + m.creado_en;
        fila.appendChild(quien);
        fila.appendChild(burbuja);
        lista.appendChild(fila);
    }

    function consultar() {
        return fetch(api + "&despues=" + ultimoId, { credentials: "same-origin", cache: "no-store" })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d) { return; }
                d.mensajes.forEach(function (m) {
                    if (m.id > ultimoId) { ultimoId = m.id; pintar(m); }
                });
                if (d.mensajes.length) { lista.scrollTop = lista.scrollHeight; }
                cerrada = d.estado === "cerrada";
                document.getElementById("grupo-nombre").style.display = d.conversacion && !cerrada ? "none" : "";
                estado.textContent = cerrada ? "Conversacion cerrada. Si escribes de nuevo se abrira una nueva." : "";
            })
            .catch(function () {});
    }

    // Cada 5 s con la pestana visible; cada 30 s si esta oculta.
    function programar() {
        clearTimeout(temporizador);
        temporizador = setTimeout(function () {
            consultar().then(programar);
        }, document.hidden ? 30000 : 5000);
    }
    document.addEventListener("visibilitychange", function () {
        if (!document.hidden) { consultar(); }
        programar();
    });

    form.addEventListener("submit", function (e) {
        e.preventDefault();
        var texto = document.getElementById("chat-texto");
        var boton = document.getElementById("chat-enviar");
        if (!texto.value.trim()) { return; }
        boton.disabled = true;
        var nuevaConversacion = cerrada;
        fetch(api, {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
                texto: texto.value,
                nombre: document.getElementById("chat-nombre").value,
                web: document.getElementById("chat-web").value
            })
        })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
            .then(function (res) {
                if (res.ok) {
                    texto.value = "";
                    estado.textContent = "";
                    if (nuevaConversacion) { lista.textContent = ""; ultimoId = 0; }
                    return consultar();
                }
                estado.textContent = (res.d && res.d.error) || "No se pudo enviar.";
            })
            .catch(function () { estado.textContent = "No se pudo enviar."; })
            .then(function () { boton.disabled = false; });
    });

    consultar().then(programar);
})();
