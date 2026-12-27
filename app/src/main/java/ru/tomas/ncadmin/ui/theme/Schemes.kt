package ru.tomas.ncadmin.ui.theme

import androidx.annotation.StringRes
import androidx.compose.ui.graphics.Color
import ru.tomas.ncadmin.R

/**
 * Цветовые схемы. «Ледник» — исходная; «Шалфей», «Песок» и «Сумерки» — приглушённые:
 * фон не чёрный и не белый, текст мягче, акценты с низкой насыщенностью.
 * Световые пятна тоже тише, чтобы текст на карточках оставался читаемым.
 */
enum class GlassScheme(@StringRes val title: Int, val dark: GlassPalette, val light: GlassPalette) {
    GLACIER(R.string.scheme_glacier, DarkGlass, LightGlass),
    SAGE(R.string.scheme_sage, SageDark, SageLight),
    SAND(R.string.scheme_sand, SandDark, SandLight),
    DUSK(R.string.scheme_dusk, DuskDark, DuskLight),
    ;

    fun palette(isDark: Boolean): GlassPalette = if (isDark) dark else light

    companion object {
        fun byName(name: String?): GlassScheme = entries.firstOrNull { it.name == name } ?: GLACIER
    }
}

/** Общее для приглушённых тёмных схем: мягкие статусные цвета и более тихая кромка стекла. */
private val SoftDark = DarkGlass.copy(
    borderTop = Color(0x26FFFFFF),
    borderBottom = Color(0x0DFFFFFF),
    hair = Color(0x14FFFFFF),
    sheen = Color(0x0DFFFFFF),
    danger = Color(0xFFE59C98),
    dangerSoft = Color(0x24E59C98),
    success = Color(0xFF93CBA6),
    successSoft = Color(0x2693CBA6),
    warning = Color(0xFFDDBE8A),
    warningSoft = Color(0x24DDBE8A),
    track = Color(0x26FFFFFF),
    shadow = Color(0x66000000),
)

/** Общее для приглушённых светлых схем. */
private val SoftLight = LightGlass.copy(
    borderTop = Color(0xCCFFFFFF),
    borderBottom = Color(0x80FFFFFF),
    sheen = Color(0x59FFFFFF),
    danger = Color(0xFFA5443F),
    dangerSoft = Color(0x17A5443F),
    success = Color(0xFF356B4C),
    successSoft = Color(0x1F356B4C),
    warning = Color(0xFF80581A),
    warningSoft = Color(0x1F80581A),
    shadow = Color(0x26302C28),
)

private val SageDark = SoftDark.copy(
    bg = Color(0xFF161B18),
    blobA = Color(0x337FA88C),
    blobB = Color(0x266F9AA0),
    blobC = Color(0x26B5B98A),
    strong = Color(0xE01E2521),
    dialog = Color(0xF7212824),
    text = Color(0xFFDDE4DE),
    text2 = Color(0xFFAFBBB2),
    text3 = Color(0xFFA0ADA4),
    accent = Color(0xFFA3C9AE),
    accentInk = Color(0xFF102016),
    accentSoft = Color(0x29A3C9AE),
    accentText = Color(0xFFCFE3D4),
    lavender = Color(0xFF8FB6BC),
)

private val SageLight = SoftLight.copy(
    bg = Color(0xFFEBF0EB),
    blobA = Color(0x80B4CDB8),
    blobB = Color(0x66B9D1CF),
    blobC = Color(0x66D8DABB),
    text = Color(0xFF26312A),
    text2 = Color(0xFF45524A),
    text3 = Color(0xFF55625A),
    accent = Color(0xFF3F6B4E),
    accentSoft = Color(0x1F3F6B4E),
    accentText = Color(0xFF375F45),
    hair = Color(0x1426312A),
    track = Color(0x2426312A),
    lavender = Color(0xFF5F8A90),
)

private val SandDark = SoftDark.copy(
    bg = Color(0xFF1C1916),
    blobA = Color(0x33B08D6A),
    blobB = Color(0x26A0766E),
    blobC = Color(0x26938F72),
    strong = Color(0xE026221E),
    dialog = Color(0xF72A2521),
    text = Color(0xFFE9E2D9),
    text2 = Color(0xFFBFB4A8),
    text3 = Color(0xFFB0A498),
    accent = Color(0xFFDDBB94),
    accentInk = Color(0xFF24190D),
    accentSoft = Color(0x29DDBB94),
    accentText = Color(0xFFEFDCC6),
    lavender = Color(0xFFC79A8E),
)

private val SandLight = SoftLight.copy(
    bg = Color(0xFFF3EEE6),
    blobA = Color(0x80E3C9A6),
    blobB = Color(0x66E4C1B5),
    blobC = Color(0x66D9D5B8),
    text = Color(0xFF352D25),
    text2 = Color(0xFF574C42),
    text3 = Color(0xFF665A4E),
    accent = Color(0xFF7F5631),
    accentSoft = Color(0x1F7F5631),
    accentText = Color(0xFF734D2B),
    hair = Color(0x14352D25),
    track = Color(0x24352D25),
    lavender = Color(0xFFA66F60),
)

private val DuskDark = SoftDark.copy(
    bg = Color(0xFF19171F),
    blobA = Color(0x338F83B5),
    blobB = Color(0x26B08BA3),
    blobC = Color(0x267C90B0),
    strong = Color(0xE023202B),
    dialog = Color(0xF7272430),
    text = Color(0xFFE4E0EA),
    text2 = Color(0xFFB8B2C3),
    text3 = Color(0xFFABA4B7),
    accent = Color(0xFFBFB2E3),
    accentInk = Color(0xFF1A1428),
    accentSoft = Color(0x29BFB2E3),
    accentText = Color(0xFFDED6F2),
    lavender = Color(0xFFC79FB8),
)

private val DuskLight = SoftLight.copy(
    bg = Color(0xFFEFEDF3),
    blobA = Color(0x80CDC3E6),
    blobB = Color(0x66E3C6D6),
    blobC = Color(0x66BFCDE3),
    text = Color(0xFF2C2836),
    text2 = Color(0xFF4E485B),
    text3 = Color(0xFF5E576C),
    accent = Color(0xFF645596),
    accentSoft = Color(0x1F645596),
    accentText = Color(0xFF594B88),
    hair = Color(0x142C2836),
    track = Color(0x242C2836),
    lavender = Color(0xFF96648A),
)
