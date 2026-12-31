<?php
/** Listas fixas iguais aos ENUMs do banco de dados. */
const STATUS_DEMANDA = ['RECEBIDA', 'PROGRAMADA', 'EM_ANDAMENTO', 'PAUSADA', 'CONCLUIDA'];
const ESTADOS_CONSERVACAO = ['BOM', 'REGULAR', 'DANIFICADO', 'EM_MANUTENCAO', 'BAIXADO'];
const STATUS_INSTRUMENTO = ['DISPONIVEL', 'EM_CALIBRACAO', 'INATIVO'];
const TIPOS_ENTRADA_ESTOQUE = ['ENTRADA_COMPRA', 'ENTRADA_RECEBIMENTO'];
const TIPOS_MOV_ESTOQUE = ['ENTRADA_COMPRA', 'ENTRADA_RECEBIMENTO', 'CONSUMO_PRODUCAO', 'AJUSTE_ENTRADA', 'AJUSTE_SAIDA'];
/** Dias para considerar uma demanda "próxima do prazo". */
const DIAS_ALERTA_PRAZO_DEMANDA = 7;

/** Transforma uma lista de ENUM em [valor => rótulo] para os <select>. */
function opcoes_enum(array $lista): array
{
    $r = [];
    foreach ($lista as $v) {
        $r[$v] = rotulo($v);
    }
    return $r;
}

/** Marca exibida no sistema (logo, título da aba, rodapé e relatórios impressos). */
const MARCA = 'ITS';
const MARCA_COMPLETA = 'ITS Inovações Tecnológicas Sustentáveis';
