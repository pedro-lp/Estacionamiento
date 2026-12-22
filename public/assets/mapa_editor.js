// Editor sencillo del mapa del terreno (JavaScript puro, pointer events).
// Cada cajon es un recuadro con posicion y tamano en proporcion 0 a 1 de la imagen, para que escale con la pantalla.
(function () {
    "use strict";
    var raiz = document.getElementById("mapa-editor");
    var lienzo = document.getElementById("mapa-lienzo");
    if (!raiz || !lienzo) { return; }

    var MIN = 0.02;
    var items = [];
    var cajas = {};
    var elegido = null;
    var sucio = false;

    var selAgregar = document.getElementById("mapa-agregar-id");
    var btnAgregar = document.getElementById("mapa-agregar");
    var inEtiqueta = document.getElementById("mapa-etiqueta");
    var selTamano = document.getElementById("mapa-tamano");
    var btnQuitar = document.getElementById("mapa-quitar");
    var btnGuardar = document.getElementById("mapa-guardar");
    var estado = document.getElementById("mapa-estado");

    function aNumero(v) { return Math.round(v * 10000) / 10000; }
    function limitar(v, a, b) { return Math.min(Math.max(v, a), b); }
    function mensaje(texto, tipo) {
        estado.textContent = texto;
        estado.className = "small mb-2 " + (tipo === "error" ? "text-danger" : (tipo === "ok" ? "text-success" : "text-muted"));
    }
    function buscar(id) {
        for (var i = 0; i < items.length; i++) { if (items[i].id === id) { return items[i]; } }
        return null;
    }
    function pintar(it) {
        var c = cajas[it.id];
        c.style.left = (it.x * 100) + "%";
        c.style.top = (it.y * 100) + "%";
        c.style.width = (it.w * 100) + "%";
        c.style.height = (it.h * 100) + "%";
        c.firstChild.textContent = it.etiqueta || String(it.id);
    }
    function elegir(it) {
        elegido = it;
        for (var id in cajas) { cajas[id].classList.toggle("seleccionado", !!it && String(it.id) === id); }
        inEtiqueta.disabled = selTamano.disabled = btnQuitar.disabled = !it;
        inEtiqueta.value = it ? it.etiqueta : "";
        selTamano.value = it && it.tamano ? it.tamano : "";
    }
    function llenarSelect() {
        var todos = JSON.parse(raiz.getAttribute("data-todos") || "[]");
        selAgregar.innerHTML = "";
        todos.forEach(function (id) {
            if (!buscar(id)) {
                var o = document.createElement("option");
                o.value = String(id);
                o.textContent = "Cajon " + id;
                selAgregar.appendChild(o);
            }
        });
        btnAgregar.disabled = selAgregar.options.length === 0;
    }

    // Arrastre y cambio de tamano con el puntero (raton, dedo o lapiz).
    function enlazar(it, caja, asa) {
        function iniciar(ev, modo) {
            ev.preventDefault();
            ev.stopPropagation();
            elegir(it);
            var r = lienzo.getBoundingClientRect();
            var base = { px: ev.clientX, py: ev.clientY, x: it.x, y: it.y, w: it.w, h: it.h };
            var destino = ev.currentTarget;
            destino.setPointerCapture(ev.pointerId);
            function mover(e) {
                var dx = (e.clientX - base.px) / r.width;
                var dy = (e.clientY - base.py) / r.height;
                if (modo === "mover") {
                    it.x = aNumero(limitar(base.x + dx, 0, 1 - it.w));
                    it.y = aNumero(limitar(base.y + dy, 0, 1 - it.h));
                } else {
                    it.w = aNumero(limitar(base.w + dx, MIN, 1 - it.x));
                    it.h = aNumero(limitar(base.h + dy, MIN, 1 - it.y));
                }
                sucio = true;
                pintar(it);
            }
            function soltar(e) {
                destino.removeEventListener("pointermove", mover);
                destino.removeEventListener("pointerup", soltar);
                destino.removeEventListener("pointercancel", soltar);
                if (destino.hasPointerCapture(e.pointerId)) { destino.releasePointerCapture(e.pointerId); }
            }
            destino.addEventListener("pointermove", mover);
            destino.addEventListener("pointerup", soltar);
            destino.addEventListener("pointercancel", soltar);
        }
        caja.addEventListener("pointerdown", function (ev) { iniciar(ev, "mover"); });
        asa.addEventListener("pointerdown", function (ev) { iniciar(ev, "tamano"); });
        caja.addEventListener("keydown", function (ev) {
            var paso = 0.01, dx = 0, dy = 0;
            if (ev.key === "ArrowLeft") { dx = -paso; } else if (ev.key === "ArrowRight") { dx = paso; }
            else if (ev.key === "ArrowUp") { dy = -paso; } else if (ev.key === "ArrowDown") { dy = paso; } else { return; }
            ev.preventDefault();
            it.x = aNumero(limitar(it.x + dx, 0, 1 - it.w));
            it.y = aNumero(limitar(it.y + dy, 0, 1 - it.h));
            sucio = true;
            pintar(it);
        });
        caja.addEventListener("focus", function () { elegir(it); });
    }

    function crear(it) {
        var caja = document.createElement("div");
        caja.className = "cajon-mapa editando";
        caja.tabIndex = 0;
        caja.setAttribute("role", "button");
        caja.setAttribute("aria-label", "Cajon " + it.id);
        var texto = document.createElement("span");
        var asa = document.createElement("span");
        asa.className = "asa";
        caja.appendChild(texto);
        caja.appendChild(asa);
        lienzo.appendChild(caja);
        cajas[it.id] = caja;
        enlazar(it, caja, asa);
        pintar(it);
    }

    function agregar(it) {
        items.push(it);
        crear(it);
    }

    JSON.parse(raiz.getAttribute("data-cajones") || "[]").forEach(function (c) {
        agregar({ id: c.id, x: c.x, y: c.y, w: c.w, h: c.h, etiqueta: c.etiqueta, tamano: c.tamano || null });
    });
    llenarSelect();
    elegir(null);

    btnAgregar.addEventListener("click", function () {
        var id = parseInt(selAgregar.value, 10);
        if (!id || buscar(id)) { return; }
        var n = items.length % 8;
        var it = { id: id, x: aNumero(0.04 + n * 0.02), y: aNumero(0.04 + n * 0.02), w: 0.1, h: 0.08, etiqueta: String(id), tamano: null };
        agregar(it);
        sucio = true;
        llenarSelect();
        elegir(it);
        cajas[id].focus();
    });
    btnQuitar.addEventListener("click", function () {
        if (!elegido) { return; }
        var id = elegido.id;
        lienzo.removeChild(cajas[id]);
        delete cajas[id];
        items = items.filter(function (i) { return i.id !== id; });
        sucio = true;
        elegir(null);
        llenarSelect();
    });
    inEtiqueta.addEventListener("input", function () {
        if (!elegido) { return; }
        elegido.etiqueta = inEtiqueta.value.slice(0, 10);
        sucio = true;
        pintar(elegido);
    });
    selTamano.addEventListener("change", function () {
        if (!elegido) { return; }
        elegido.tamano = selTamano.value || null;
        sucio = true;
    });
    lienzo.addEventListener("pointerdown", function (ev) {
        if (ev.target === lienzo || ev.target.tagName === "IMG") { elegir(null); }
    });

    btnGuardar.addEventListener("click", function () {
        btnGuardar.disabled = true;
        mensaje("Guardando...", "");
        var cuerpo = {
            csrf_token: raiz.getAttribute("data-csrf"),
            cajones: items.map(function (i) {
                var w = Math.min(i.w, aNumero(1 - i.x));
                var h = Math.min(i.h, aNumero(1 - i.y));
                return { id: i.id, x: i.x, y: i.y, w: w, h: h, etiqueta: i.etiqueta, tamano: i.tamano };
            })
        };
        fetch(raiz.getAttribute("data-guardar"), {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(cuerpo)
        }).then(function (r) {
            return r.json().catch(function () { return { ok: false, error: "Respuesta no valida del servidor." }; });
        }).then(function (d) {
            if (d && d.ok) { sucio = false; mensaje("Mapa guardado (" + d.guardados + " cajones).", "ok"); }
            else { mensaje((d && d.error) || "No se pudo guardar.", "error"); }
        }).catch(function () {
            mensaje("No se pudo conectar con el servidor.", "error");
        }).then(function () { btnGuardar.disabled = false; });
    });

    window.addEventListener("beforeunload", function (ev) {
        if (sucio) { ev.preventDefault(); ev.returnValue = ""; }
    });
})();
