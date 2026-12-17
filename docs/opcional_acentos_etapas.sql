-- OPCIONAL: altera apenas DADOS (nomes exibidos), não a estrutura do banco.
-- Motivo: o script original grava os nomes sem acento ("Secoes").
USE gestao_metalmecanica;
UPDATE etapas_producao SET nome = 'Seções' WHERE codigo = 'SECOES';
UPDATE unidades_medida SET nome = 'Peça' WHERE codigo = 'PC';
