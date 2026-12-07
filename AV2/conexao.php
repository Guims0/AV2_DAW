<?php
    date_default_timezone_set("America/Sao_Paulo");
    ini_set("display_errors", "0");
    session_set_cookie_params(array("httponly" => true, "samesite" => "Lax"));
    session_start();
    mysqli_report(MYSQLI_REPORT_OFF);
    header("Content-Type: application/json; charset=utf-8");

    $servidor = "localhost";
    $username = "root";
    $senha = "";
    $database = "albergue";
    $conn = new mysqli($servidor, $username, $senha, $database);
    if ($conn->connect_error) {
        die(json_encode(array("ok" => false, "erro" => "Conexao falhou, avise o administrador do sistema")));
    }
    $conn->set_charset("utf8mb4");
    $conn->query("SET time_zone = '-03:00'");

    function responde($ok, $dados = null, $erro = "") {
        echo json_encode(array("ok" => $ok, "dados" => $dados, "erro" => $erro));
        exit;
    }

    function exigeLogin() {
        if (!isset($_SESSION["id"])) {
            responde(false, null, "Voce precisa fazer login");
        }
    }

    function exigeAdmin() {
        exigeLogin();
        if ($_SESSION["tipo"] != "admin") {
            responde(false, null, "Apenas o administrador pode fazer isso");
        }
    }

    function consulta($conn, $sql) {
        $resultado = $conn->query($sql);
        $arr = array();
        while ($linha = $resultado->fetch_assoc()) {
            $arr[] = $linha;
        }
        return $arr;
    }

    function dataValida($d) {
        $x = DateTime::createFromFormat("Y-m-d", (string)$d);
        return $x && $x->format("Y-m-d") == $d;
    }
?>