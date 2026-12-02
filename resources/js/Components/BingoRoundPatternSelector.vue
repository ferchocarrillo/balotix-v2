<script setup>
import { ref, computed, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({
    modelValue: {
        type: Array,
        default: () => ['line', 'four_corners', 'full_house'],
    },
    maxRounds: {
        type: Number,
        default: 3,
    },
    ballType: {
        type: [String, Number],
        default: '75',
    },
});

const emit = defineEmits(['update:modelValue']);

const isNinetyBall = computed(() => String(props.ballType) === '90');

// Opciones exclusivas para Bingo de 90 balotas (cartón 3 filas x 9 columnas)
const ninetyBallOptions = [
    {
        key: 'line',
        name: 'Línea (1 Fila)',
        description: 'Completa una fila horizontal del cartón',
        grid90: [
            [1, 1, 1, 1, 1, 1, 1, 1, 1],
            [0, 0, 0, 0, 0, 0, 0, 0, 0],
            [0, 0, 0, 0, 0, 0, 0, 0, 0],
        ],
    },
    {
        key: 'double_line',
        name: 'Doble Línea (2 Filas)',
        description: 'Completa dos filas horizontales del cartón',
        grid90: [
            [1, 1, 1, 1, 1, 1, 1, 1, 1],
            [1, 1, 1, 1, 1, 1, 1, 1, 1],
            [0, 0, 0, 0, 0, 0, 0, 0, 0],
        ],
    },
    {
        key: 'full_house',
        name: 'Cartón Lleno (Apagón)',
        description: 'Completa las 3 filas (15 números) del cartón',
        grid90: [
            [1, 1, 1, 1, 1, 1, 1, 1, 1],
            [1, 1, 1, 1, 1, 1, 1, 1, 1],
            [1, 1, 1, 1, 1, 1, 1, 1, 1],
        ],
    },
];

const validNinetyKeys = new Set(ninetyBallOptions.map((o) => o.key));

const fallbackCatalog = {
    // =========================================================================
    // 1. LÍNEAS Y COLUMNAS (22 figuras)
    // =========================================================================
    line: {
        name: 'Línea Simple (Cualquier H/V/D)',
        category: 'Líneas',
        mask: [1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    },
    double_line: {
        name: 'Doble Línea Horizontal (Cualquiera)',
        category: 'Líneas',
        mask: [1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1],
    },
    row_2: {
        name: 'Línea Horizontal Fila 2',
        category: 'Líneas',
        mask: [0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    },
    row_3: {
        name: 'Línea Horizontal Fila 3 (Central)',
        category: 'Líneas',
        mask: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    },
    row_4: {
        name: 'Línea Horizontal Fila 4',
        category: 'Líneas',
        mask: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0],
    },
    row_5: {
        name: 'Línea Horizontal Fila 5 (Inferior)',
        category: 'Líneas',
        mask: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1],
    },
    rows_1_2: {
        name: 'Doble Línea Superior (Filas 1 y 2)',
        category: 'Líneas',
        mask: [1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    },
    rows_2_3: {
        name: 'Doble Línea Media Sup. (Filas 2 y 3)',
        category: 'Líneas',
        mask: [0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    },
    rows_3_4: {
        name: 'Doble Línea Media Inf. (Filas 3 y 4)',
        category: 'Líneas',
        mask: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0],
    },
    rows_4_5: {
        name: 'Doble Línea Inferior (Filas 4 y 5)',
        category: 'Líneas',
        mask: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1],
    },
    rows_2_4: {
        name: 'Doble Línea Interna (Filas 2 y 4)',
        category: 'Líneas',
        mask: [0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0],
    },
    col_b: {
        name: 'Columna B',
        category: 'Líneas',
        mask: [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0],
    },
    col_i: {
        name: 'Columna I',
        category: 'Líneas',
        mask: [0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0],
    },
    col_n: {
        name: 'Columna N',
        category: 'Líneas',
        mask: [0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0],
    },
    col_g: {
        name: 'Columna G',
        category: 'Líneas',
        mask: [0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0],
    },
    col_o: {
        name: 'Columna O',
        category: 'Líneas',
        mask: [0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1],
    },
    cols_bi: {
        name: 'Columnas B + I',
        category: 'Líneas',
        mask: [1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0],
    },
    cols_in: {
        name: 'Columnas I + N',
        category: 'Líneas',
        mask: [0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0],
    },
    cols_ng: {
        name: 'Columnas N + G',
        category: 'Líneas',
        mask: [0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0],
    },
    cols_go: {
        name: 'Columnas G + O',
        category: 'Líneas',
        mask: [0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1],
    },
    cols_ig: {
        name: 'Columnas I + G',
        category: 'Líneas',
        mask: [0, 1, 0, 1, 0, 0, 1, 0, 1, 0, 0, 1, 0, 1, 0, 0, 1, 0, 1, 0, 0, 1, 0, 1, 0],
    },
    railroad: {
        name: 'Carrilera (Columnas B + O)',
        category: 'Líneas',
        mask: [1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1],
    },

    // =========================================================================
    // 2. CLÁSICAS Y GEOMÉTRICAS / BÁSICOS (17 figuras)
    // =========================================================================
    four_corners: {
        name: '4 Esquinas',
        category: 'Clásicas',
        mask: [1, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 1],
    },
    inner_corners: {
        name: '4 Esquinas Internas',
        category: 'Clásicas',
        mask: [0, 0, 0, 0, 0, 0, 1, 0, 1, 0, 0, 0, 0, 0, 0, 0, 1, 0, 1, 0, 0, 0, 0, 0, 0],
    },
    diag_left_right: {
        name: 'Diagonal Principal (\\)',
        category: 'Clásicas',
        mask: [1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1],
    },
    diag_right_left: {
        name: 'Diagonal Invertida (/)',
        category: 'Clásicas',
        mask: [0, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 0],
    },
    cols_bno: {
        name: 'Triple Columna (B + N + O)',
        category: 'Clásicas',
        mask: [1, 0, 1, 0, 1, 1, 0, 1, 0, 1, 1, 0, 1, 0, 1, 1, 0, 1, 0, 1, 1, 0, 1, 0, 1],
    },
    rows_1_3_5: {
        name: 'Triple Línea Horizontal (Filas 1, 3 y 5)',
        category: 'Clásicas',
        mask: [1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1],
    },
    full_house: {
        name: 'Cartón Lleno (Apagón)',
        category: 'Clásicas',
        mask: [1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1],
    },
    outer_frame: {
        name: 'Marco Exterior (Cuadro Grande)',
        category: 'Clásicas',
        mask: [1, 1, 1, 1, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 1, 1, 1, 1],
    },
    inner_frame: {
        name: 'Marco Interior (Cuadro Chico)',
        category: 'Clásicas',
        mask: [0, 0, 0, 0, 0, 0, 1, 1, 1, 0, 0, 1, 1, 1, 0, 0, 1, 1, 1, 0, 0, 0, 0, 0, 0],
    },
    plus_cross: {
        name: 'Cruz Central (+)',
        category: 'Clásicas',
        mask: [0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0],
    },
    big_diamond: {
        name: 'Rombo Grande',
        category: 'Clásicas',
        mask: [0, 0, 1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 0],
    },
    solid_diamond: {
        name: 'Diamante Relleno',
        category: 'Clásicas',
        mask: [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0],
    },
    hourglass: {
        name: 'Reloj de Arena',
        category: 'Clásicas',
        mask: [1, 1, 1, 1, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 1, 0, 1, 1, 1, 1, 1],
    },
    bowtie: {
        name: 'Corbatín / Moño',
        category: 'Clásicas',
        mask: [1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 0, 1, 0, 1, 1, 1, 0, 1, 1, 1, 0, 0, 0, 1],
    },
    checkerboard: {
        name: 'Tablero de Ajedrez',
        category: 'Clásicas',
        mask: [1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1],
    },
    postage_stamp: {
        name: 'Estampilla (Esquina Sup. Der.)',
        category: 'Clásicas',
        mask: [0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    },
    six_pack: {
        name: 'Six Pack (Bloque 2x3)',
        category: 'Clásicas',
        mask: [1, 1, 1, 0, 0, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    },

    // =========================================================================
    // 3. LETRAS DEL ABECEDARIO A - Z (26 figuras)
    // =========================================================================
    letter_a: { name: 'Letra A', category: 'Letras', mask: [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1] },
    letter_b: { name: 'Letra B', category: 'Letras', mask: [1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0] },
    letter_c: { name: 'Letra C', category: 'Letras', mask: [0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1] },
    letter_d: { name: 'Letra D', category: 'Letras', mask: [1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0] },
    letter_e: { name: 'Letra E', category: 'Letras', mask: [1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 1, 1, 1, 0, 1, 0, 0, 0, 0, 1, 1, 1, 1, 1] },
    letter_f: { name: 'Letra F', category: 'Letras', mask: [1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 1, 1, 1, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0] },
    letter_g: { name: 'Letra G', category: 'Letras', mask: [0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 0, 1, 1, 1, 1, 0, 0, 0, 1, 0, 1, 1, 1, 1] },
    letter_h: { name: 'Letra H', category: 'Letras', mask: [1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1] },
    letter_i: { name: 'Letra I', category: 'Letras', mask: [1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 1, 1, 1, 1, 1] },
    letter_j: { name: 'Letra J', category: 'Letras', mask: [0, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 1, 0, 0, 1, 0, 0, 1, 1, 0, 0] },
    letter_k: { name: 'Letra K', category: 'Letras', mask: [1, 0, 0, 1, 0, 1, 0, 1, 0, 0, 1, 1, 0, 0, 0, 1, 0, 1, 0, 0, 1, 0, 0, 1, 0] },
    letter_l: { name: 'Letra L', category: 'Letras', mask: [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 1, 1, 1, 1] },
    letter_m: { name: 'Letra M', category: 'Letras', mask: [1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 0, 1, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1] },
    letter_n: { name: 'Letra N', category: 'Letras', mask: [1, 0, 0, 0, 1, 1, 1, 0, 0, 1, 1, 0, 1, 0, 1, 1, 0, 0, 1, 1, 1, 0, 0, 0, 1] },
    letter_o: { name: 'Letra O', category: 'Letras', mask: [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0] },
    letter_p: { name: 'Letra P', category: 'Letras', mask: [1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0] },
    letter_q: { name: 'Letra Q', category: 'Letras', mask: [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 0, 1, 0, 1, 1, 0, 0, 1, 0, 0, 1, 1, 0, 1] },
    letter_r: { name: 'Letra R', category: 'Letras', mask: [1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0, 1, 0, 1, 0, 0, 1, 0, 0, 1, 0] },
    letter_s: { name: 'Letra S', category: 'Letras', mask: [0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0] },
    letter_t: { name: 'Letra T', category: 'Letras', mask: [1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0] },
    letter_u: { name: 'Letra U', category: 'Letras', mask: [1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0] },
    letter_v: { name: 'Letra V', category: 'Letras', mask: [1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 0] },
    letter_w: { name: 'Letra W', category: 'Letras', mask: [1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 1, 0, 1, 0, 1, 1, 1, 0, 1, 1, 1, 0, 0, 0, 1] },
    letter_x: { name: 'Letra X', category: 'Letras', mask: [1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1] },
    letter_y: { name: 'Letra Y', category: 'Letras', mask: [1, 0, 0, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0] },
    letter_z: { name: 'Letra Z', category: 'Letras', mask: [1, 1, 1, 1, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1] },

    // =========================================================================
    // 4. NÚMEROS 0 - 9 (10 figuras)
    // =========================================================================
    num_0: { name: 'Número 0', category: 'Números', mask: [0, 1, 1, 1, 0, 1, 0, 0, 1, 1, 1, 0, 1, 0, 1, 1, 1, 0, 0, 1, 0, 1, 1, 1, 0] },
    num_1: { name: 'Número 1', category: 'Números', mask: [0, 0, 1, 0, 0, 0, 1, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1, 1, 1, 0] },
    num_2: { name: 'Número 2', category: 'Números', mask: [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 0, 0, 1, 1, 0, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1] },
    num_3: { name: 'Número 3', category: 'Números', mask: [1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0] },
    num_4: { name: 'Número 4', category: 'Números', mask: [1, 0, 0, 1, 0, 1, 0, 0, 1, 0, 1, 1, 1, 1, 1, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0] },
    num_5: { name: 'Número 5', category: 'Números', mask: [1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 1, 1, 1, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 0] },
    num_6: { name: 'Número 6', category: 'Números', mask: [0, 1, 1, 1, 0, 1, 0, 0, 0, 0, 1, 1, 1, 1, 0, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0] },
    num_7: { name: 'Número 7', category: 'Números', mask: [1, 1, 1, 1, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0, 0] },
    num_8: { name: 'Número 8', category: 'Números', mask: [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0] },
    num_9: { name: 'Número 9', category: 'Números', mask: [0, 1, 1, 1, 0, 1, 0, 0, 0, 1, 0, 1, 1, 1, 1, 0, 0, 0, 0, 1, 0, 1, 1, 1, 0] },

    // =========================================================================
    // 5. FIGURAS TEMÁTICAS Y ESPECIALES (18 figuras -> Total: 93 figuras)
    // =========================================================================
    heart: { name: 'Corazón', category: 'Especiales', mask: [0, 1, 0, 1, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0] },
    arrow_up: { name: 'Flecha Arriba', category: 'Especiales', mask: [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 1, 0, 1, 0, 1, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0] },
    arrow_down: { name: 'Flecha Abajo', category: 'Especiales', mask: [0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 1, 0, 1, 0, 1, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0] },
    arrow_right: { name: 'Flecha Derecha', category: 'Especiales', mask: [0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 1, 1, 1, 1, 1, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0] },
    arrow_left: { name: 'Flecha Izquierda', category: 'Especiales', mask: [0, 0, 1, 0, 0, 0, 1, 0, 0, 0, 1, 1, 1, 1, 1, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0] },
    pyramid: { name: 'Pirámide / Triángulo', category: 'Especiales', mask: [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0] },
    inverted_pyramid: { name: 'Copa / Pirámide Invertida', category: 'Especiales', mask: [1, 1, 1, 1, 1, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1, 1, 1, 0] },
    christmas_tree: { name: 'Árbol de Navidad', category: 'Especiales', mask: [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 1, 1, 1, 0] },
    airplane: { name: 'Avión', category: 'Especiales', mask: [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 1, 1, 1, 0] },
    house: { name: 'Casita', category: 'Especiales', mask: [0, 0, 1, 0, 0, 0, 1, 0, 1, 0, 1, 1, 1, 1, 1, 1, 0, 0, 0, 1, 1, 1, 1, 1, 1] },
    crown: { name: 'Corona Real', category: 'Especiales', mask: [1, 0, 1, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0] },
    stairs: { name: 'Escalera', category: 'Especiales', mask: [0, 0, 0, 0, 1, 0, 0, 0, 1, 1, 0, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1] },
    lightning: { name: 'Rayo', category: 'Especiales', mask: [0, 0, 1, 1, 0, 0, 1, 1, 0, 0, 1, 1, 1, 1, 0, 0, 0, 1, 1, 0, 0, 1, 1, 0, 0] },
    umbrella: { name: 'Paraguas', category: 'Especiales', mask: [0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1, 1, 0, 0] },
    butterfly: { name: 'Mariposa', category: 'Especiales', mask: [1, 1, 0, 1, 1, 1, 1, 1, 1, 1, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 1, 1, 0, 1, 1] },
    clover: { name: 'Trébol de la Suerte', category: 'Especiales', mask: [0, 1, 0, 1, 0, 1, 1, 1, 1, 1, 0, 1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 1, 0, 1, 0] },
    anchor: { name: 'Ancla', category: 'Especiales', mask: [0, 0, 1, 0, 0, 0, 1, 1, 1, 0, 0, 0, 1, 0, 0, 1, 0, 1, 0, 1, 0, 1, 1, 1, 0] },
    smiley: { name: 'Carita Feliz', category: 'Especiales', mask: [0, 1, 0, 1, 0, 0, 1, 0, 1, 0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 1, 0, 1, 1, 1, 0] },
};

const page = usePage();
const catalog = computed(() => {
    const shared = page.props.bingoPatternsCatalog;
    return shared && Object.keys(shared).length > 0 ? shared : fallbackCatalog;
});

const safeMaxRounds = computed(() => Math.max(1, Number(props.maxRounds || 1)));
const canAddMoreRounds = computed(() => props.modelValue.length < safeMaxRounds.value);
const isSingleRoundReplaceMode = computed(() => safeMaxRounds.value === 1 && props.modelValue.length >= 1);

const buildDefaultNinetyRounds = (count) => {
    const rounds = [];
    for (let i = 0; i < count; i++) {
        rounds.push(i === count - 1 ? 'full_house' : 'line');
    }
    return rounds;
};

watch(
    [isNinetyBall, safeMaxRounds],
    ([ninety, newMax]) => {
        if (ninety) {
            const filtered = props.modelValue.filter((k) => validNinetyKeys.has(k));
            let next = filtered.length > 0 ? filtered : buildDefaultNinetyRounds(newMax);
            if (next.length > newMax) {
                next = next.slice(0, newMax);
            }
            if (JSON.stringify(next) !== JSON.stringify(props.modelValue)) {
                emit('update:modelValue', next);
            }
        } else if (props.modelValue.length > newMax) {
            emit('update:modelValue', props.modelValue.slice(0, newMax));
        }
    },
    { immediate: true }
);

const categories = [
    { key: 'Líneas', label: 'Líneas' },
    { key: 'Clásicas', label: 'Básicos' },
    { key: 'Letras', label: 'Letras' },
    { key: 'Números', label: 'Números' },
    { key: 'Especiales', label: 'Especiales' },
];

const activeCategory = ref('Líneas');
const searchQuery = ref('');
const lastSelectedKey = ref(props.modelValue[0] || 'line');

const categoryItems = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return Object.entries(catalog.value)
        .filter(([, def]) => {
            if (q) {
                return def.name.toLowerCase().includes(q) || def.category.toLowerCase().includes(q);
            }
            return def.category === activeCategory.value;
        })
        .map(([key, def]) => ({ key, ...def }));
});

const getPatternName = (key) => {
    if (isNinetyBall.value) {
        const opt = ninetyBallOptions.find((o) => o.key === key);
        if (opt) return opt.name;
    }
    return catalog.value[key]?.name || key;
};

const getMask = (keyOrDef) => {
    const def = typeof keyOrDef === 'string' ? catalog.value[keyOrDef] : keyOrDef;
    return Array.isArray(def?.mask) && def.mask.length === 25 ? def.mask : Array(25).fill(0);
};

const getNinetyGrid = (key) => {
    const opt = ninetyBallOptions.find((o) => o.key === key);
    if (opt) return opt.grid90;
    return key === 'full_house'
        ? ninetyBallOptions[2].grid90
        : ninetyBallOptions[0].grid90;
};

const addPatternToRound = (key) => {
    if (isNinetyBall.value && !validNinetyKeys.has(key)) return;
    if (!isNinetyBall.value && !catalog.value[key]) return;

    lastSelectedKey.value = key;

    // Si es evento de 1 sola ronda y ya tiene 1 figura, reemplazarla directamente al hacer clic
    if (isSingleRoundReplaceMode.value) {
        emit('update:modelValue', [key]);
        return;
    }

    if (!canAddMoreRounds.value) return;
    emit('update:modelValue', [...props.modelValue, key]);
};

const removeRoundAt = (index) => {
    if (props.modelValue.length <= 1) return;
    const copy = [...props.modelValue];
    copy.splice(index, 1);
    emit('update:modelValue', copy);
};

const moveRound = (index, direction) => {
    const target = index + direction;
    if (target < 0 || target >= props.modelValue.length) return;
    const copy = [...props.modelValue];
    [copy[index], copy[target]] = [copy[target], copy[index]];
    emit('update:modelValue', copy);
};
</script>

<template>
    <div
        class="lg:h-[466px] rounded-2xl border-2 border-white/95 bg-[#0B0F19] p-3.5 space-y-3 shadow-[0_0_24px_rgba(255,255,255,0.5),inset_0_0_10px_rgba(255,255,255,0.15)]">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/25 pb-2">
            <div>
                <h4 class="text-xs font-black uppercase tracking-wider text-amber-400">
                    {{ isNinetyBall ? 'Configuración de Rondas — Bingo 90 Balotas' : 'Programación Visual de Rondas y Figuras' }}
                </h4>
                <p class="text-[11px] text-slate-400">
                    <template v-if="isSingleRoundReplaceMode">
                        Evento de <strong class="text-white">1 ronda</strong>: toca cualquier figura para <strong
                            class="text-amber-300">reemplazar</strong> la figura activa.
                    </template>
                    <template v-else-if="isNinetyBall">
                        En 90 balotas el cartón es de <strong class="text-white">3×9</strong>: cada ronda se juega por
                        <strong class="text-emerald-400">Línea</strong> o <strong class="text-emerald-400">Cartón
                            Lleno</strong>.
                    </template>
                    <template v-else>
                        Cada figura muestra su miniatura 5×5. Toca <strong class="text-emerald-400">+</strong> o la
                        figura
                        para agregarla a las rondas.
                    </template>
                </p>
            </div>
            <span
                class="px-2.5 py-1 rounded-lg bg-slate-900 border border-white/80 shadow-[0_0_10px_rgba(255,255,255,0.35)] font-mono text-xs font-black text-white">
                {{ modelValue.length }} / {{ safeMaxRounds }} ronda{{ safeMaxRounds === 1 ? '' : 's' }}
            </span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            <!-- COLUMNA IZQUIERDA (8 cols) -->
            <div class="lg:col-span-8 space-y-2">
                <!-- MODO 90 BALOTAS -->
                <div v-if="isNinetyBall" class="h-[332px] flex flex-col justify-center space-y-2.5">
                    <div v-for="opt in ninetyBallOptions" :key="opt.key" @click="addPatternToRound(opt.key)" :class="[
                        'cursor-pointer p-3.5 rounded-xl border transition flex items-center justify-between gap-4',
                        modelValue.includes(opt.key)
                            ? 'border-white bg-blue-600/25 text-white shadow-[0_0_14px_rgba(255,255,255,0.45)]'
                            : 'border-white/50 bg-[#0E1525] text-slate-300 hover:border-white'
                    ]">
                        <div class="flex items-center gap-3.5 min-w-0">
                            <!-- Miniatura 3x9 -->
                            <div class="p-1.5 rounded bg-slate-950 border border-white/30 shrink-0 space-y-[2px]">
                                <div v-for="(r, rI) in opt.grid90" :key="rI" class="grid grid-cols-9 gap-[1.5px]">
                                    <span v-for="(bit, cI) in r" :key="cI" class="w-[4px] h-[4px] rounded-[0.5px]"
                                        :class="bit ? 'bg-blue-400 shadow-[0_0_3px_#60a5fa]' : 'bg-slate-800/90'"></span>
                                </div>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-black text-white truncate">{{ opt.name }}</p>
                                <p class="text-[11px] text-slate-400 truncate">{{ opt.description }}</p>
                            </div>
                        </div>

                        <button type="button" @click.stop="addPatternToRound(opt.key)"
                            :disabled="!canAddMoreRounds && !isSingleRoundReplaceMode"
                            :title="isSingleRoundReplaceMode ? 'Usar esta figura' : 'Agregar a la ronda'"
                            class="px-2.5 py-1 rounded-lg bg-emerald-500/20 hover:bg-emerald-500/40 text-emerald-300 border border-emerald-400/40 disabled:opacity-25 text-[11px] font-black shrink-0 transition">
                            {{ isSingleRoundReplaceMode ? (modelValue[0] === opt.key ? '✓ Activa' : 'Usar') : '+ Ronda'
                            }}
                        </button>
                    </div>
                </div>

                <!-- MODO 75 BALOTAS (93 FIGURAS 5x5) -->
                <template v-else>
                    <div
                        class="grid grid-cols-5 gap-1.5 bg-[#0E1525] p-1 rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)]">
                        <button v-for="cat in categories" :key="cat.key" type="button"
                            @click="activeCategory = cat.key; searchQuery = ''" :class="[
                                'py-1.5 px-2 rounded-lg text-xs font-bold transition',
                                !searchQuery && activeCategory === cat.key
                                    ? 'bg-blue-600 text-white shadow'
                                    : 'text-slate-400 hover:text-white'
                            ]">
                            {{ cat.label }}
                        </button>
                    </div>

                    <div class="relative">
                        <input v-model="searchQuery" type="text"
                            placeholder="Buscar figura por nombre (ej: Columna B, Corazón, Letra M, 7)..."
                            class="w-full rounded-xl border border-white/70 bg-[#0E1525] text-white placeholder-slate-500 text-xs py-1.5 px-3 focus:border-white focus:ring-white/30" />
                        <button v-if="searchQuery" type="button" @click="searchQuery = ''"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[11px] text-slate-400 hover:text-white">
                            ✕
                        </button>
                    </div>

                    <div :class="[
                        'grid gap-1.5 h-[298px] overflow-y-auto pr-1 content-start',
                        !searchQuery && activeCategory === 'Letras'
                            ? 'grid-cols-2 sm:grid-cols-5'
                            : 'grid-cols-2 sm:grid-cols-3'
                    ]">
                        <div v-for="item in categoryItems" :key="item.key" @click="addPatternToRound(item.key)" :class="[
                            'cursor-pointer px-2.5 py-2 rounded-xl border text-left text-xs font-semibold transition flex items-center justify-between gap-2 h-[44px]',
                            modelValue.includes(item.key)
                                ? 'border-white bg-blue-600/25 text-white shadow-[0_0_14px_rgba(255,255,255,0.45)]'
                                : 'border-white/50 bg-[#0E1525] text-slate-300 hover:border-white'
                        ]">
                            <div class="flex items-center gap-2 min-w-0">
                                <div
                                    class="grid grid-cols-5 gap-[1.5px] p-1 rounded bg-slate-950 border border-white/30 shrink-0">
                                    <span v-for="(active, idx) in getMask(item)" :key="idx"
                                        class="w-[3.5px] h-[3.5px] rounded-[0.5px]" :class="[
                                            idx === 12
                                                ? 'bg-amber-400'
                                                : active
                                                    ? 'bg-blue-400 shadow-[0_0_3px_#60a5fa]'
                                                    : 'bg-slate-800/90'
                                        ]"></span>
                                </div>
                                <span class="truncate text-[11px] font-semibold">{{ item.name }}</span>
                            </div>

                            <button type="button" @click.stop="addPatternToRound(item.key)"
                                :disabled="!canAddMoreRounds && !isSingleRoundReplaceMode"
                                :title="isSingleRoundReplaceMode ? 'Usar esta figura' : 'Agregar a la ronda'"
                                class="w-5 h-5 rounded-md bg-emerald-500/20 hover:bg-emerald-500/40 text-emerald-300 border border-emerald-400/40 disabled:opacity-25 flex items-center justify-center text-xs font-black shrink-0 transition">
                                {{ isSingleRoundReplaceMode ? (modelValue[0] === item.key ? '✓' : '↻') : '+' }}
                            </button>
                        </div>
                    </div>
                </template>
            </div>

            <!-- COLUMNA DERECHA (4 cols): Rondas Configuradas -->
            <div
                class="lg:col-span-4 flex flex-col space-y-2.5 bg-[#0E1525] border-2 border-white/85 shadow-[0_0_18px_rgba(255,255,255,0.4)] rounded-2xl p-3.5 h-[332px]">
                <div class="flex items-center justify-between shrink-0">
                    <span class="text-xs font-black text-blue-300 uppercase tracking-wider">
                        Rondas del Sorteo
                    </span>
                    <span class="text-[11px] font-mono text-slate-400">
                        {{ isSingleRoundReplaceMode ? 'Clic izq. reemplaza' : (canAddMoreRounds ? 'Espacio disponible' : 'Límite alcanzado') }}
                    </span>
                </div>

                <div class="w-full space-y-1.5 flex-1 overflow-y-auto pr-0.5">
                    <div v-for="(patKey, idx) in modelValue" :key="`${patKey}-${idx}`" @click="lastSelectedKey = patKey"
                        class="cursor-pointer flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg bg-[#0B0F19] border border-white/40 hover:border-white text-xs">
                        <div class="flex items-center gap-2 min-w-0">
                            <template v-if="isNinetyBall">
                                <div class="p-0.5 rounded bg-slate-950 border border-white/25 shrink-0 space-y-[1px]">
                                    <div v-for="(r, rI) in getNinetyGrid(patKey)" :key="rI"
                                        class="grid grid-cols-9 gap-[1px]">
                                        <span v-for="(bit, cI) in r" :key="cI" class="w-[2px] h-[2px]"
                                            :class="bit ? 'bg-blue-400' : 'bg-slate-800'"></span>
                                    </div>
                                </div>
                            </template>
                            <template v-else>
                                <div
                                    class="grid grid-cols-5 gap-[1px] p-0.5 rounded bg-slate-950 border border-white/25 shrink-0">
                                    <span v-for="(active, mIdx) in getMask(patKey)" :key="mIdx"
                                        class="w-[2.5px] h-[2.5px]"
                                        :class="mIdx === 12 ? 'bg-amber-400' : active ? 'bg-blue-400' : 'bg-slate-800'"></span>
                                </div>
                            </template>
                            <span class="font-bold text-slate-200 truncate">
                                <strong class="text-amber-400">{{ idx + 1 }}.</strong> {{ getPatternName(patKey) }}
                            </span>
                        </div>

                        <div class="flex items-center gap-1 shrink-0" @click.stop>
                            <button v-if="idx > 0" type="button" @click="moveRound(idx, -1)"
                                class="px-1 text-slate-400 hover:text-white" title="Subir">↑</button>
                            <button v-if="idx < modelValue.length - 1" type="button" @click="moveRound(idx, 1)"
                                class="px-1 text-slate-400 hover:text-white" title="Bajar">↓</button>
                            <button type="button" @click="removeRoundAt(idx)" :disabled="modelValue.length <= 1"
                                class="px-1.5 py-0.5 rounded bg-rose-500/20 text-rose-300 hover:bg-rose-500/30 disabled:opacity-30 text-[10px] font-bold">
                                Eliminar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>