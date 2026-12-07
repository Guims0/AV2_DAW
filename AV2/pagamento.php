<?php
    include "conexao.php";
    exigeLogin();
    $acao = isset($_REQUEST["acao"]) ? $_REQUEST["acao"] : "";
    $admin = ($_SESSION["tipo"] == "admin");

    function cartaoValido($num) {
        if (!preg_match('/^\d{13,19}$/', $num)) return false;
        $soma = 0; $alt = false;
        for ($i = strlen($num) - 1; $i >= 0; $i--) {
            $d = (int)$num[$i];
            if ($alt) { $d *= 2; if ($d > 9) $d -= 9; }
            $soma += $d; $alt = !$alt;
        }
        return $soma % 10 == 0;
    }

    if ($acao == "listar") {
        $sql = "SELECT p.id, p.id_agendamento, p.valor, p.cartao_final, p.status, p.data_pagamento
                FROM Pagamento p JOIN Agendamento a ON a.id = p.id_agendamento
                " . ($admin ? "" : "WHERE a.id_cliente = " . (int)$_SESSION["id"]) . "
                ORDER BY p.id DESC";
        responde(true, consulta($conn, $sql));
    }

    if ($acao == "criar") {
        $id = (int)$_POST["id_agendamento"];
        $numero = preg_replace('/\D/', '', $_POST["numero"]);
        $cvv = $_POST["cvv"];
        $validade = $_POST["validade"];

        $stmt = $conn->prepare("SELECT a.*, DATEDIFF(a.data_fim, a.data_inicio) * c.preco_diaria AS valor
                                FROM Agendamento a JOIN Cama c ON c.id = a.id_cama WHERE a.id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $a = $stmt->get_result()->fetch_assoc();
        if (!$a || $a["id_cliente"] != $_SESSION["id"]) { responde(false, null, "Agendamento nao encontrado"); }
        if ($a["status"] != "ativo") { responde(false, null, "Agendamento cancelado"); }
        if ($conn->query("SELECT id FROM Pagamento WHERE id_agendamento = $id")->num_rows > 0) {
            responde(false, null, "Esse agendamento ja foi pago");
        }
        if (!cartaoValido($numero) || !preg_match('/^\d{3,4}$/', $cvv) || !preg_match('/^(0[1-9]|1[0-2])\/\d{2}$/', $validade)) {
            responde(false, null, "Dados do cartao invalidos");
        }
        $mes = (int)substr($validade, 0, 2); $ano = 2000 + (int)substr($validade, 3, 2);
        if ($ano < (int)date("Y") || ($ano == (int)date("Y") && $mes < (int)date("n"))) {
            responde(false, null, "Cartao vencido");
        }
        $final = substr($numero, -4);
        $valor = $a["valor"];
        $stmt = $conn->prepare("INSERT INTO Pagamento (id_agendamento, valor, cartao_final) VALUES (?,?,?)");
        $stmt->bind_param("ids", $id, $valor, $final);
        if (!$stmt->execute()) {
            responde(false, null, "Esse agendamento ja foi pago");
        }
        responde(true, "Pagamento de R$ " . number_format($valor, 2, ",", ".") . " aprovado");
    }

    responde(false, null, "Acao invalida");
?>