<?php
//header('Cache-Control: no cache'); //no cache
//session_cache_limiter('private_no_expire');
#session_start();
require __DIR__ . '/../conexion.php';
require_permission("reportes.ver");
/*while ($mostrar = mysqli_fetch_array($result)) {
    $mostrar['pago'];
}*/
//mysqli_close($conexion);
?>
<html lang="es">

<head>
    <!-- titulo de la pagina-->
    <title>Ocupacion por cajón</title>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="assets/vendor/chartjs/chart.umd.min.js"></script>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/app.css">
</head>

<!-- cuerpo de la pagina-->
<body class="parking-app">
    <div align="center">
        <h1>Ocupación por cajón</h1><br>
        <h4>Fecha Inicial: <?php echo h($_SESSION['fecInicio'] ?? '') ?><br>Fecha Final: <?php echo h($_SESSION['fecFin'] ?? '') ?></h4><br>
    </div>
    <!-- se crea el canvas donde ira la grafica-->
    <canvas id="myChart"></canvas>
    <br>
    <div align="center">
    <!-- se crea la etiqueta donde va el mensaje-->
        <h3 name="mensaje" id="mensaje"></h3>
    </div>
</body>
<!-- se comienza a realizar el script-->
<script>
    var datos = [];
    <?php
    #$result = mysqli_query($conexion, "SELECT count(*) from resguardo WHERE id_cajon = '$i' AND fecha BETWEEN '2020-11-20 00:00:00' AND '2020-11-30 00:00:00'");
    #se hace un bucle de repeticion para los 24 cajones
    for ($i = 1; $i <= 24; $i++) {
        $mostrar = db_one(
            "SELECT COUNT(*) AS total FROM resguardo WHERE cliente_id = ? AND id_cajon = ? AND fecha BETWEEN ? AND ?",
            "iiss",
            active_client_id(),
            $i,
            $_SESSION['fecInicio'] ?? date('Y-m-d 00:00:00'),
            $_SESSION['fecFin'] ?? date('Y-m-d 23:59:59')
        ) ?>
        datos.push(<?= (int) ($mostrar['total'] ?? 0) ?>);
    <?php
    }
    ?>
    var cajones = [];
    for (i = 1; i <= 24; i++) {
        cajones.push('Cajon N°' + i);
    }
    //se hace la suma total
    let total = 0;
    datos.forEach(function(a) {
        total += a;
    });
    //se manda un mensaje a la etiqueta para que se muestre
    document.getElementById("mensaje").innerHTML = "Total de resguardos: " + total;

    //se comienza a realizar la grafica de barras
    var ctx = document.getElementById("myChart").getContext("2d");
    var myChart = new Chart(ctx, {
        type: "bar",
        data: {
            labels: cajones,
            datasets: [{
                data: datos,
                backgroundColor: [
                    'rgba(255, 99, 132, 0.1)',
                    'rgba(54, 162, 235, 0.1)',
                    'rgba(255, 206, 86, 0.1)',
                    'rgba(75, 192, 192, 0.1)',
                    'rgba(153, 102, 255, 0.1)',
                    'rgba(255, 159, 64, 0.1)',
                    'rgba(255, 99, 132, 0.1)',
                    'rgba(54, 162, 235, 0.1)',
                    'rgba(255, 206, 86, 0.1)',
                    'rgba(75, 192, 192, 0.1)',
                    'rgba(153, 102, 255, 0.1)',
                    'rgba(255, 159, 64, 0.1)',
                    'rgba(255, 99, 132, 0.1)',
                    'rgba(54, 162, 235, 0.1)',
                    'rgba(255, 206, 86, 0.1)',
                    'rgba(75, 192, 192, 0.1)',
                    'rgba(153, 102, 255, 0.1)',
                    'rgba(255, 159, 64, 0.1)',
                    'rgba(255, 99, 132, 0.1)',
                    'rgba(54, 162, 235, 0.1)',
                    'rgba(255, 206, 86, 0.1)',
                    'rgba(75, 192, 192, 0.1)',
                    'rgba(153, 102, 255, 0.1)',
                    'rgba(255, 159, 64, 0.1)',

                ],
                borderColor: [
                    'rgba(255, 99, 132, 1)',
                    'rgba(54, 162, 235, 1)',
                    'rgba(255, 206, 86, 1)',
                    'rgba(75, 192, 192, 1)',
                    'rgba(153, 102, 255, 1)',
                    'rgba(255, 159, 64, 1)',
                    'rgba(255, 99, 132, 1)',
                    'rgba(54, 162, 235, 1)',
                    'rgba(255, 206, 86, 1)',
                    'rgba(75, 192, 192, 1)',
                    'rgba(153, 102, 255, 1)',
                    'rgba(255, 159, 64, 1)',
                    'rgba(255, 99, 132, 1)',
                    'rgba(54, 162, 235, 1)',
                    'rgba(255, 206, 86, 1)',
                    'rgba(75, 192, 192, 1)',
                    'rgba(153, 102, 255, 1)',
                    'rgba(255, 159, 64, 1)',
                    'rgba(255, 99, 132, 1)',
                    'rgba(54, 162, 235, 1)',
                    'rgba(255, 206, 86, 1)',
                    'rgba(75, 192, 192, 1)',
                    'rgba(153, 102, 255, 1)',
                    'rgba(255, 159, 64, 1)'
                ],
                borderWidth: 1
            }]
        },
        options: {
            scales: {
                y: {
                    beginAtZero: true
                }
            },
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    enabled: true
                }
            }
        }
    });
</script>
<br><br>
<!-- boton para regresar al inicio-->
<div align="center">
    <a class="btn btn-parking" href="index.php">Ir al inicio</a>
</div>
<br>

</html>
