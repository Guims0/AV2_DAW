<?php
    include "conexao.php";
    $acao = isset($_REQUEST["acao"]) ? $_REQUEST["acao"] : "";

    if ($acao == "cadastro") {
        $nome  = trim($_POST["nome"]);
        $email = trim($_POST["email"]);
        $senha = $_POST["senha"];
        if ($nome == "" || $email == "" || strlen($senha) < 4) {
            responde(false, null, "Preencha nome, email e senha (minimo 4 caracteres)");
        }
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO Cliente (nome, email, senha) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $nome, $email, $hash);
        if ($stmt->execute()) {
            responde(true, "Cadastro realizado, faca o login");
        }
        responde(false, null, "Email ja cadastrado");
    }

    if ($acao == "login") {
        $email = trim($_POST["email"]);
        $senha = $_POST["senha"];
        $stmt = $conn->prepare("SELECT id, nome, senha, tipo FROM Cliente WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $linha = $stmt->get_result()->fetch_assoc();
        if ($linha && password_verify($senha, $linha["senha"])) {
            $_SESSION["id"] = $linha["id"];
            $_SESSION["nome"] = $linha["nome"];
            $_SESSION["tipo"] = $linha["tipo"];
            responde(true, array("nome" => $linha["nome"], "tipo" => $linha["tipo"]));
        }
        responde(false, null, "Email ou senha invalidos");
    }

    if ($acao == "logout") {
        session_destroy();
        responde(true, "Saiu");
    }

    if ($acao == "sessao") {
        exigeLogin();
        responde(true, array("id" => $_SESSION["id"], "nome" => $_SESSION["nome"], "tipo" => $_SESSION["tipo"]));
    }

    responde(false, null, "Acao invalida");
?>