package ru.tomas.ncadmin.ui.common

import androidx.compose.runtime.compositionLocalOf
import ru.tomas.ncadmin.L
import ru.tomas.ncadmin.R
import ru.tomas.ncadmin.data.repo.AdminRole

/** Права текущего аккаунта — экраны прячут действия, которые сервер не разрешит. */
val LocalAdminRole = compositionLocalOf { AdminRole() }

/** Короткое название роли: «Администратор», «Администратор групп» и т. п. */
fun roleLabel(role: AdminRole): String = when {
    role.isAdmin -> L.s(R.string.role_admin)
    role.isDelegatedAdmin -> L.s(R.string.role_delegated)
    role.subadminGroups.isNotEmpty() -> L.s(R.string.role_groupadmin)
    else -> L.s(R.string.role_settings_only)
}
