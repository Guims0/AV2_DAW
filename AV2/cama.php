<?php
    include "conexao.php";
    exigeLogin();
    $acao = isset($_REQUEST["acao"]) ? $_REQUEST["acao"] : "";

    if ($acao == "listar") {
        $inicio = (isset($_GET["inicio"]) && dataValida($_GET["inicio"])) ? $_GET["inicio"] : date("Y-m-d");
        $dias   = (isset($_GET["dias"]) && (int)$_GET["dias"] > 0) ? min((int)$_GET["dias"], 365) : 1;
        $fim    = date("Y-m-d", strtotime($inicio . " +$dias days"));

        $sql = "SELECT c.id, c.id_quarto, q.nome AS quarto, q.tem_banheiro, c.tipo, c.posicao,
                       c.sol_manha, c.perto_janela, c.perto_porta, c.preco_diaria,
                       IF(EXISTS(SELECT 1 FROM Agendamento a
                                 WHERE a.id_cama = c.id AND a.status = 'ativo'
                                   AND a.data_inicio < ? AND a.data_fim > ?),
                          'alugada', 'livre') AS status
                FROM Cama c JOIN Quarto q ON q.id = c.id_quarto";
        if (isset($_GET["banheiro"]) && $_GET["banheiro"] != "") {
            $sql .= " WHERE q.tem_banheiro = " . (int)$_GET["banheiro"];
        }
        $sql .= " ORDER BY c.id_quarto, c.id";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $fim, $inicio);
        $stmt->execute();
        $res = $stmt->get_result();
        $arr = array();
        while ($linha = $res->fetch_assoc()) { $arr[] = $linha; }
        responde(true, $arr);
    }

    if ($acao == "criar" || $acao == "editar") {
        exigeAdmin();
        $id_quarto = (int)$_POST["id_quarto"];
        $tipo = $_POST["tipo"];
        $posicao = $_POST["posicao"];
        $sol = (int)$_POST["sol_manha"];
        $janela = (int)$_POST["perto_janela"];
        $porta = (int)$_POST["perto_porta"];
        $preco = (float)$_POST["preco_diaria"];
        if (!in_array($tipo, array("beliche", "normal")) || !in_array($posicao, array("cima", "baixo", "nenhuma")) || $preco <= 0) {
            responde(false, null, "Dados da cama invalidos");
        }
        $quarto = $conn->query("SELECT qtd_camas FROM Quarto WHERE id = $id_quarto")->fetch_assoc();
        if (!$quarto) {
            responde(false, null, "Escolha um quarto valido");
        }
        $n = (int)$conn->query("SELECT COUNT(*) AS n FROM Cama WHERE id_quarto = $id_quarto")->fetch_assoc()["n"];

        if ($acao == "criar") {
            if ($n >= $quarto["qtd_camas"]) {
                responde(false, null, "Quarto cheio: ja tem $n de " . $quarto["qtd_camas"] . " camas. Aumente as vagas do quarto ou escolha outro");
            }
            $stmt = $conn->prepare("INSERT INTO Cama (id_quarto, tipo, posicao, sol_manha, perto_janela, perto_porta, preco_diaria) VALUES (?,?,?,?,?,?,?)");
            $stmt->bind_param("issiiid", $id_quarto, $tipo, $posicao, $sol, $janela, $porta, $preco);
        } else {
            $id = (int)$_POST["id"];
            $atual = $conn->query("SELECT id_quarto FROM Cama WHERE id = $id")->fetch_assoc();
            if (!$atual) {
                responde(false, null, "Cama nao encontrada");
            }
            if ($atual["id_quarto"] != $id_quarto && $n >= $quarto["qtd_camas"]) {
                responde(false, null, "O quarto escolhido ja esta cheio");
            }
            $stmt = $conn->prepare("UPDATE Cama SET id_quarto=?, tipo=?, posicao=?, sol_manha=?, perto_janela=?, perto_porta=?, preco_diaria=? WHERE id=?");
            $stmt->bind_param("issiiidi", $id_quarto, $tipo, $posicao, $sol, $janela, $porta, $preco, $id);
        }
        if ($stmt->execute()) { responde(true, "Cama salva"); }
        responde(false, null, "Erro ao salvar a cama");
    }

    if ($acao == "excluir") {
        exigeAdmin();
        $id = (int)$_POST["id"];
        $ativos = (int)$conn->query("SELECT COUNT(*) AS n FROM Agendamento WHERE id_cama = $id AND status = 'ativo'")->fetch_assoc()["n"];
        if ($ativos > 0) {
            responde(false, null, "Nao e possivel excluir: a cama tem $ativos reserva(s) ativa(s). Cancele-as primeiro");
        }
        $conn->begin_transaction();
        $conn->query("DELETE p FROM Pagamento p JOIN Agendamento a ON a.id = p.id_agendamento WHERE a.id_cama = $id");
        $conn->query("DELETE FROM Agendamento WHERE id_cama = $id");
        $conn->query("DELETE FROM Cama WHERE id = $id");
        if ($conn->affected_rows > 0) {
            $conn->commit();
            responde(true, "Cama excluida");
        }
        $conn->rollback();
        responde(false, null, "Cama nao encontrada");
    }

    responde(false, null, "Acao invalida");
?>