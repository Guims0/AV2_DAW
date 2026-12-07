<?php
    include "conexao.php";
    exigeLogin();
    $acao = isset($_REQUEST["acao"]) ? $_REQUEST["acao"] : "";
    $admin = ($_SESSION["tipo"] == "admin");

    function dentroDoPrazo($data_inicio) {
        $limite = new DateTime($data_inicio . " 12:00:00");
        $limite->modify("-3 days");
        return (new DateTime()) <= $limite;
    }

    function camaLivre($conn, $id_cama, $inicio, $fim, $ignorar = 0) {
        $stmt = $conn->prepare("SELECT id FROM Agendamento
            WHERE id_cama = ? AND status = 'ativo' AND id <> ?
            AND data_inicio < ? AND data_fim > ? FOR UPDATE");
        $stmt->bind_param("iiss", $id_cama, $ignorar, $fim, $inicio);
        $stmt->execute();
        return $stmt->get_result()->num_rows == 0;
    }

    function travaCama($conn, $id_cama) {
        $r = $conn->query("SELECT id FROM Cama WHERE id = $id_cama FOR UPDATE");
        return $r && $r->num_rows > 0;
    }

    function validaPeriodo($inicio, $dias) {
        if (!dataValida($inicio)) { responde(false, null, "Data de inicio invalida"); }
        if ($dias < 1 || $dias > 365) { responde(false, null, "O numero de dias deve ser de 1 a 365"); }
        if ($inicio < date("Y-m-d")) { responde(false, null, "A data de inicio nao pode estar no passado"); }
    }

    if ($acao == "listar") {
        $sql = "SELECT a.id, a.data_inicio, a.data_fim, a.id_cama, a.id_cliente, a.status,
                       cl.nome AS cliente, q.nome AS quarto, c.tipo, c.posicao, c.preco_diaria,
                       DATEDIFF(a.data_fim, a.data_inicio) AS dias,
                       DATEDIFF(a.data_fim, a.data_inicio) * c.preco_diaria AS valor,
                       p.id AS id_pagamento, p.status AS status_pagamento
                FROM Agendamento a
                JOIN Cama c ON c.id = a.id_cama
                JOIN Quarto q ON q.id = c.id_quarto
                JOIN Cliente cl ON cl.id = a.id_cliente
                LEFT JOIN Pagamento p ON p.id_agendamento = a.id
                " . ($admin ? "" : "WHERE a.id_cliente = " . (int)$_SESSION["id"]) . "
                ORDER BY a.data_inicio DESC";
        responde(true, consulta($conn, $sql));
    }

    if ($acao == "criar") {
        $inicio = isset($_POST["data_inicio"]) ? $_POST["data_inicio"] : "";
        $dias = isset($_POST["dias"]) ? (int)$_POST["dias"] : 0;
        $ids = array_unique(array_filter(array_map("intval", explode(",", isset($_POST["id_camas"]) ? $_POST["id_camas"] : ""))));
        sort($ids);
        if (count($ids) == 0) {
            responde(false, null, "Marque ao menos uma cama");
        }
        validaPeriodo($inicio, $dias);
        $fim = date("Y-m-d", strtotime($inicio . " +$dias days"));
        $id_cliente = (int)$_SESSION["id"];

        $conn->begin_transaction();
        foreach ($ids as $id_cama) {
            if (!travaCama($conn, $id_cama) || !camaLivre($conn, $id_cama, $inicio, $fim)) {
                $conn->rollback();
                responde(false, null, "A cama $id_cama nao esta disponivel nesse periodo");
            }
            $stmt = $conn->prepare("INSERT INTO Agendamento (data_inicio, data_fim, id_cama, id_cliente) VALUES (?,?,?,?)");
            $stmt->bind_param("ssii", $inicio, $fim, $id_cama, $id_cliente);
            if (!$stmt->execute()) {
                $conn->rollback();
                responde(false, null, "Nao foi possivel gravar a reserva da cama $id_cama");
            }
        }
        $conn->commit();
        responde(true, "Reserva criada. Agora faca o pagamento.");
    }

    function pegaAgendamento($conn, $id, $admin) {
        $stmt = $conn->prepare("SELECT * FROM Agendamento WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $a = $stmt->get_result()->fetch_assoc();
        if (!$a || (!$admin && $a["id_cliente"] != $_SESSION["id"])) {
            responde(false, null, "Agendamento nao encontrado");
        }
        if ($a["status"] != "ativo") {
            responde(false, null, "Agendamento ja cancelado");
        }
        return $a;
    }

    if ($acao == "editar") {
        $id = (int)$_POST["id"];
        $a = pegaAgendamento($conn, $id, $admin);
        $inicio = isset($_POST["data_inicio"]) ? $_POST["data_inicio"] : "";
        $dias = isset($_POST["dias"]) ? (int)$_POST["dias"] : 0;
        validaPeriodo($inicio, $dias);
                if (!$admin && !dentroDoPrazo($a["data_inicio"])) {
            responde(false, null, "So e possivel alterar ate 3 dias antes do inicio");
        }
        if ($conn->query("SELECT id FROM Pagamento WHERE id_agendamento = $id AND status='pago'")->num_rows > 0) {
            if (!$admin) {
                responde(false, null, "Reserva ja paga: cancele e reserve novamente");
            }
            $dias_atuais = (new DateTime($a["data_inicio"]))->diff(new DateTime($a["data_fim"]))->days;
            if ($dias != $dias_atuais) {
                responde(false, null, "Reserva ja paga: so e possivel mudar a data de inicio, mantendo os $dias_atuais dia(s). Para mudar a quantidade de dias, cancele e crie outra reserva");
            }
        }
        $fim = date("Y-m-d", strtotime($inicio . " +$dias days"));
        $conn->begin_transaction();
        if (!travaCama($conn, (int)$a["id_cama"]) || !camaLivre($conn, $a["id_cama"], $inicio, $fim, $id)) {
            $conn->rollback();
            responde(false, null, "Cama indisponivel nesse novo periodo");
        }
        $stmt = $conn->prepare("UPDATE Agendamento SET data_inicio=?, data_fim=? WHERE id=?");
        $stmt->bind_param("ssi", $inicio, $fim, $id);
        if (!$stmt->execute()) {
            $conn->rollback();
            responde(false, null, "Nao foi possivel alterar a reserva");
        }
        $conn->commit();
        responde(true, "Reserva alterada");
    }

    if ($acao == "cancelar") {
        $id = (int)$_POST["id"];
        $a = pegaAgendamento($conn, $id, $admin);
               if (!$admin && !dentroDoPrazo($a["data_inicio"])) {
            responde(false, null, "Cancelamento so e permitido ate 3 dias antes do inicio");
        }
        if ($admin && $a["data_fim"] < date("Y-m-d")) {
            responde(false, null, "A estadia ja foi encerrada, nao e possivel cancelar");
        }
        $conn->query("UPDATE Agendamento SET status = 'cancelado' WHERE id = $id");
        $conn->query("UPDATE Pagamento SET status = 'estornado' WHERE id_agendamento = $id");
        responde(true, "Reserva cancelada");
    }

    responde(false, null, "Acao invalida");
?>