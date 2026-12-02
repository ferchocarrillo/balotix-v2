<?php

return [
    // =========================================================================
    // 1. LÍNEAS Y COLUMNAS (22 figuras)
    // =========================================================================
    'line' => [
        'name' => 'Línea Simple (Cualquier H/V/D)',
        'category' => 'Líneas',
        'dynamic' => 'line',
        'mask' => [1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    ],
    'double_line' => [
        'name' => 'Doble Línea Horizontal (Cualquiera)',
        'category' => 'Líneas',
        'dynamic' => 'double_line',
        'mask' => [1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1],
    ],
    'row_2' => [
        'name' => 'Línea Horizontal Fila 2',
        'category' => 'Líneas',
        'mask' => [0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    ],
    'row_3' => [
        'name' => 'Línea Horizontal Fila 3 (Central)',
        'category' => 'Líneas',
        'mask' => [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    ],
    'row_4' => [
        'name' => 'Línea Horizontal Fila 4',
        'category' => 'Líneas',
        'mask' => [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0],
    ],
    'row_5' => [
        'name' => 'Línea Horizontal Fila 5 (Inferior)',
        'category' => 'Líneas',
        'mask' => [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1],
    ],
    'rows_1_2' => [
        'name' => 'Doble Línea Superior (Filas 1 y 2)',
        'category' => 'Líneas',
        'mask' => [1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    ],
    'rows_2_3' => [
        'name' => 'Doble Línea Media Sup. (Filas 2 y 3)',
        'category' => 'Líneas',
        'mask' => [0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    ],
    'rows_3_4' => [
        'name' => 'Doble Línea Media Inf. (Filas 3 y 4)',
        'category' => 'Líneas',
        'mask' => [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0],
    ],
    'rows_4_5' => [
        'name' => 'Doble Línea Inferior (Filas 4 y 5)',
        'category' => 'Líneas',
        'mask' => [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1],
    ],
    'rows_2_4' => [
        'name' => 'Doble Línea Interna (Filas 2 y 4)',
        'category' => 'Líneas',
        'mask' => [0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0],
    ],
    'col_b' => [
        'name' => 'Columna B',
        'category' => 'Líneas',
        'mask' => [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0],
    ],
    'col_i' => [
        'name' => 'Columna I',
        'category' => 'Líneas',
        'mask' => [0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0],
    ],
    'col_n' => [
        'name' => 'Columna N',
        'category' => 'Líneas',
        'mask' => [0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0],
    ],
    'col_g' => [
        'name' => 'Columna G',
        'category' => 'Líneas',
        'mask' => [0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0],
    ],
    'col_o' => [
        'name' => 'Columna O',
        'category' => 'Líneas',
        'mask' => [0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1],
    ],
    'cols_bi' => [
        'name' => 'Columnas B + I',
        'category' => 'Líneas',
        'mask' => [1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0],
    ],
    'cols_in' => [
        'name' => 'Columnas I + N',
        'category' => 'Líneas',
        'mask' => [0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0],
    ],
    'cols_ng' => [
        'name' => 'Columnas N + G',
        'category' => 'Líneas',
        'mask' => [0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0],
    ],
    'cols_go' => [
        'name' => 'Columnas G + O',
        'category' => 'Líneas',
        'mask' => [0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1],
    ],
    'cols_ig' => [
        'name' => 'Columnas I + G',
        'category' => 'Líneas',
        'mask' => [0, 1, 0, 1, 0, 0, 1, 0, 1, 0, 0, 1, 0, 1, 0, 0, 1, 0, 1, 0, 0, 1, 0, 1, 0],
    ],
    'railroad' => [
        'name' => 'Carrilera (Columnas B + O)',
        'category' => 'Líneas',
        'mask' => [1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1],
    ],

    // =========================================================================
    // 2. CLÁSICAS Y GEOMÉTRICAS / BÁSICOS (17 figuras)
    // =========================================================================
    'four_corners' => [
        'name' => '4 Esquinas',
        'category' => 'Clásicas',
        'mask' => [1, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 1],
    ],
    'inner_corners' => [
        'name' => '4 Esquinas Internas',
        'category' => 'Clásicas',
        'mask' => [0, 0, 0, 0, 0, 0, 1, 0, 1, 0, 0, 0, 0, 0, 0, 0, 1, 0, 1, 0, 0, 0, 0, 0, 0],
    ],
    'diag_left_right' => [
        'name' => 'Diagonal Principal (\\)',
        'category' => 'Clásicas',
        'mask' => [1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1],
    ],
    'diag_right_left' => [
        'name' => 'Diagonal Invertida (/)',
        'category' => 'Clásicas',
        'mask' => [0, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 0],
    ],
    'cols_bno' => [
        'name' => 'Triple Columna (B + N + O)',
        'category' => 'Clásicas',
        'mask' => [1, 0, 1, 0, 1, 1, 0, 1, 0, 1, 1, 0, 1, 0, 1, 1, 0, 1, 0, 1, 1, 0, 1, 0, 1],
    ],
    'rows_1_3_5' => [
        'name' => 'Triple Línea Horizontal (Filas 1, 3 y 5)',
        'category' => 'Clásicas',
        'mask' => [1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1],
    ],
    'full_house' => [
        'name' => 'Cartón Lleno (Apagón)',
        'category' => 'Clásicas',
        'mask' => [1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1],
    ],
    'outer_frame' => [
        'name' => 'Marco Exterior (Cuadro Grande)',
        'category' => 'Clásicas',
        'mask' => [1, 1, 1, 1, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 1, 1, 1, 1],
    ],
    'inner_frame' => [
        'name' => 'Marco Interior (Cuadro Chico)',
        'category' => 'Clásicas',
        'mask' => [0, 0, 0, 0, 0, 0, 1, 1, 1, 0, 0, 1, 1, 1, 0, 0, 1, 1, 1, 0, 0, 0, 0, 0, 0],
    ],
    'plus_cross' => [
        'name' => 'Cruz Central (+)',
        'category' => 'Clásicas',
        'mask' => [0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0],
    ],
    'big_diamond' => [
        'name' => 'Rombo Grande',
        'category' => 'Clásicas',
        'mask' => [0, 0, 1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 0],
    ],
    'solid_diamond' => [
        'name' => 'Diamante Relleno',
        'category' => 'Clásicas',
        'mask' => [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0],
    ],
    'hourglass' => [
        'name' => 'Reloj de Arena',
        'category' => 'Clásicas',
        'mask' => [1, 1, 1, 1, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 1, 0, 1, 1, 1, 1, 1],
    ],
    'bowtie' => [
        'name' => 'Corbatín / Moño',
        'category' => 'Clásicas',
        'mask' => [1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 0, 1, 0, 1, 1, 1, 0, 1, 1, 1, 0, 0, 0, 1],
    ],
    'checkerboard' => [
        'name' => 'Tablero de Ajedrez',
        'category' => 'Clásicas',
        'mask' => [1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1],
    ],
    'postage_stamp' => [
        'name' => 'Estampilla (Esquina Sup. Der.)',
        'category' => 'Clásicas',
        'mask' => [0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    ],
    'six_pack' => [
        'name' => 'Six Pack (Bloque 2x3)',
        'category' => 'Clásicas',
        'mask' => [1, 1, 1, 0, 0, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    ],

    // =========================================================================
    // 3. LETRAS DEL ABECEDARIO A - Z (26 figuras)
    // =========================================================================
    'letter_a' => ['name' => 'Letra A', 'category' => 'Letras', 'mask' => [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1]],
    'letter_b' => ['name' => 'Letra B', 'category' => 'Letras', 'mask' => [1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0]],
    'letter_c' => ['name' => 'Letra C', 'category' => 'Letras', 'mask' => [0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1]],
    'letter_d' => ['name' => 'Letra D', 'category' => 'Letras', 'mask' => [1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0]],
    'letter_e' => ['name' => 'Letra E', 'category' => 'Letras', 'mask' => [1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 1, 1, 1, 0, 1, 0, 0, 0, 0, 1, 1, 1, 1, 1]],
    'letter_f' => ['name' => 'Letra F', 'category' => 'Letras', 'mask' => [1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 1, 1, 1, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0]],
    'letter_g' => ['name' => 'Letra G', 'category' => 'Letras', 'mask' => [0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 0, 1, 1, 1, 1, 0, 0, 0, 1, 0, 1, 1, 1, 1]],
    'letter_h' => ['name' => 'Letra H', 'category' => 'Letras', 'mask' => [1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1]],
    'letter_i' => ['name' => 'Letra I', 'category' => 'Letras', 'mask' => [1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 1, 1, 1, 1, 1]],
    'letter_j' => ['name' => 'Letra J', 'category' => 'Letras', 'mask' => [0, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 1, 0, 0, 1, 0, 0, 1, 1, 0, 0]],
    'letter_k' => ['name' => 'Letra K', 'category' => 'Letras', 'mask' => [1, 0, 0, 1, 0, 1, 0, 1, 0, 0, 1, 1, 0, 0, 0, 1, 0, 1, 0, 0, 1, 0, 0, 1, 0]],
    'letter_l' => ['name' => 'Letra L', 'category' => 'Letras', 'mask' => [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 1, 1, 1, 1]],
    'letter_m' => ['name' => 'Letra M', 'category' => 'Letras', 'mask' => [1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 0, 1, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1]],
    'letter_n' => ['name' => 'Letra N', 'category' => 'Letras', 'mask' => [1, 0, 0, 0, 1, 1, 1, 0, 0, 1, 1, 0, 1, 0, 1, 1, 0, 0, 1, 1, 1, 0, 0, 0, 1]],
    'letter_o' => ['name' => 'Letra O', 'category' => 'Letras', 'mask' => [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0]],
    'letter_p' => ['name' => 'Letra P', 'category' => 'Letras', 'mask' => [1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0]],
    'letter_q' => ['name' => 'Letra Q', 'category' => 'Letras', 'mask' => [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 0, 1, 0, 1, 1, 0, 0, 1, 0, 0, 1, 1, 0, 1]],
    'letter_r' => ['name' => 'Letra R', 'category' => 'Letras', 'mask' => [1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0, 1, 0, 1, 0, 0, 1, 0, 0, 1, 0]],
    'letter_s' => ['name' => 'Letra S', 'category' => 'Letras', 'mask' => [0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0]],
    'letter_t' => ['name' => 'Letra T', 'category' => 'Letras', 'mask' => [1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0]],
    'letter_u' => ['name' => 'Letra U', 'category' => 'Letras', 'mask' => [1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0]],
    'letter_v' => ['name' => 'Letra V', 'category' => 'Letras', 'mask' => [1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 0]],
    'letter_w' => ['name' => 'Letra W', 'category' => 'Letras', 'mask' => [1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 1, 0, 1, 1, 1, 0, 1, 1, 1, 0, 0, 0, 1]],
    'letter_x' => ['name' => 'Letra X', 'category' => 'Letras', 'mask' => [1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1]],
    'letter_y' => ['name' => 'Letra Y', 'category' => 'Letras', 'mask' => [1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0]],
    'letter_z' => ['name' => 'Letra Z', 'category' => 'Letras', 'mask' => [1, 1, 1, 1, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1]],

    // =========================================================================
    // 4. NÚMEROS 0 - 9 (10 figuras)
    // =========================================================================
    'num_0' => ['name' => 'Número 0', 'category' => 'Números', 'mask' => [0, 1, 1, 1, 0, 1, 0, 0, 1, 1, 1, 0, 1, 0, 1, 1, 1, 0, 0, 1, 0, 1, 1, 1, 0]],
    'num_1' => ['name' => 'Número 1', 'category' => 'Números', 'mask' => [0, 0, 1, 0, 0, 0, 1, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1, 1, 1, 0]],
    'num_2' => ['name' => 'Número 2', 'category' => 'Números', 'mask' => [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 0, 0, 1, 1, 0, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1]],
    'num_3' => ['name' => 'Número 3', 'category' => 'Números', 'mask' => [1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0]],
    'num_4' => ['name' => 'Número 4', 'category' => 'Números', 'mask' => [1, 0, 0, 1, 0, 1, 0, 0, 1, 0, 1, 1, 1, 1, 1, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0]],
    'num_5' => ['name' => 'Número 5', 'category' => 'Números', 'mask' => [1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0]],
    'num_6' => ['name' => 'Número 6', 'category' => 'Números', 'mask' => [0, 1, 1, 1, 0, 1, 0, 0, 0, 0, 1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0]],
    'num_7' => ['name' => 'Número 7', 'category' => 'Números', 'mask' => [1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0]],
    'num_8' => ['name' => 'Número 8', 'category' => 'Números', 'mask' => [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0]],
    'num_9' => ['name' => 'Número 9', 'category' => 'Números', 'mask' => [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 0, 1, 1, 1, 1, 0, 0, 0, 0, 1, 0, 1, 1, 1, 0]],

    // =========================================================================
    // 5. FIGURAS TEMÁTICAS Y ESPECIALES (18 figuras -> Total: 93 figuras)
    // =========================================================================
    'heart' => ['name' => 'Corazón', 'category' => 'Especiales', 'mask' => [0, 1, 0, 1, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0]],
    'arrow_up' => ['name' => 'Flecha Arriba', 'category' => 'Especiales', 'mask' => [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 1, 0, 1, 0, 1, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0]],
    'arrow_down' => ['name' => 'Flecha Abajo', 'category' => 'Especiales', 'mask' => [0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 1, 0, 1, 0, 1, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0]],
    'arrow_right' => ['name' => 'Flecha Derecha', 'category' => 'Especiales', 'mask' => [0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 1, 1, 1, 1, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0]],
    'arrow_left' => ['name' => 'Flecha Izquierda', 'category' => 'Especiales', 'mask' => [0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0]],
    'pyramid' => ['name' => 'Pirámide / Triángulo', 'category' => 'Especiales', 'mask' => [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
    'inverted_pyramid' => ['name' => 'Copa / Pirámide Invertida', 'category' => 'Especiales', 'mask' => [1, 1, 1, 1, 1, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1, 1, 1, 0]],
    'christmas_tree' => ['name' => 'Árbol de Navidad', 'category' => 'Especiales', 'mask' => [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 1, 1, 1, 0]],
    'airplane' => ['name' => 'Avión', 'category' => 'Especiales', 'mask' => [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 1, 1, 1, 0]],
    'house' => ['name' => 'Casita', 'category' => 'Especiales', 'mask' => [0, 0, 1, 0, 0, 0, 1, 0, 1, 0, 1, 1, 1, 1, 1, 1, 0, 0, 0, 1, 1, 1, 1, 1, 1]],
    'crown' => ['name' => 'Corona Real', 'category' => 'Especiales', 'mask' => [1, 0, 1, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
    'stairs' => ['name' => 'Escalera', 'category' => 'Especiales', 'mask' => [0, 0, 0, 0, 1, 0, 0, 0, 1, 1, 0, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1]],
    'lightning' => ['name' => 'Rayo', 'category' => 'Especiales', 'mask' => [0, 0, 1, 1, 0, 0, 1, 1, 0, 0, 1, 1, 1, 1, 0, 0, 0, 1, 1, 0, 0, 1, 1, 0, 0]],
    'umbrella' => ['name' => 'Paraguas', 'category' => 'Especiales', 'mask' => [0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1, 1, 0, 0]],
    'butterfly' => ['name' => 'Mariposa', 'category' => 'Especiales', 'mask' => [1, 1, 0, 1, 1, 1, 1, 1, 1, 1, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 1, 1, 0, 1, 1]],
    'clover' => ['name' => 'Trébol de la Suerte', 'category' => 'Especiales', 'mask' => [0, 1, 0, 1, 0, 1, 1, 1, 1, 1, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 1, 0, 1, 0]],
    'anchor' => ['name' => 'Ancla', 'category' => 'Especiales', 'mask' => [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0, 1, 0, 1, 0, 1, 0, 1, 1, 1, 0]],
    'smiley' => ['name' => 'Carita Feliz', 'category' => 'Especiales', 'mask' => [0, 1, 0, 1, 0, 0, 1, 0, 1, 0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0]],
];
