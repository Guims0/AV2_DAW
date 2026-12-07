<?php
    include "conexao.php";
    exigeLogin();
    $acao = isset($_REQUEST["acao"]) ? $_REQUEST["acao"] : "";

    if ($acao == "listar") {
        $sql = "SELECT q.id, q.nome, q.qtd_camas, q.tem_banheiro,
                       (SELECT COUNT(*) FROM Cama c WHERE c.id_quarto = q.id) AS camas_cadastradas
                FROM Quarto q ORDER BY q.id";
        responde(true, consulta($conn, $sql));
    }

    if ($acao == "criar" || $acao == "editar") {
        exigeAdmin();
        $nome = trim($_POST["nome"]);
        $qtd = (int)$_POST["qtd_camas"];
        $banheiro = (int)$_POST["tem_banheiro"] == 1 ? 1 : 0;
        if ($nome == "" || $qtd < 1) {
            responde(false, null, "Informe o nome e a quantidade de vagas (minimo 1)");
        }
        if ($acao == "criar") {
            $stmt = $conn->prepare("INSERT INTO Quarto (nome, qtd_camas, tem_banheiro) VALUES (?,?,?)");
            $stmt->bind_param("sii", $nome, $qtd, $banheiro);
        } else {
            $id = (int)$_POST["id"];
            $n = (int)$conn->query("SELECT COUNT(*) AS n FROM Cama WHERE id_quarto = $id")->fetch_assoc()["n"];
            if ($qtd < $n) {
                responde(false, null, "O quarto ja tem $n camas cadastradas, o numero de vagas nao pode ser menor");
            }
            $stmt = $conn->prepare("UPDATE Quarto SET nome=?, qtd_camas=?, tem_banheiro=? WHERE id=?");
            $stmt->bind_param("siii", $nome, $qtd, $banheiro, $id);
        }
        if ($stmt->execute()) { responde(true, "Quarto salvo"); }
        responde(false, null, "Erro ao salvar o quarto");
    }

    if ($acao == "excluir") {
        exigeAdmin();
        $id = (int)$_POST["id"];
        $n = (int)$conn->query("SELECT COUNT(*) AS n FROM Cama WHERE id_quarto = $id")->fetch_assoc()["n"];
        if ($n > 0) {
            responde(false, null, "Nao e possivel excluir: o quarto tem $n camas cadastradas. Exclua as camas primeiro");
        }
        $stmt = $conn->prepare("DELETE FROM Quarto WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute() && $stmt->affected_rows > 0) { responde(true, "Quarto excluido"); }
        responde(false, null, "Quarto nao encontrado");
    }

    responde(false, null, "Acao invalida");
?>