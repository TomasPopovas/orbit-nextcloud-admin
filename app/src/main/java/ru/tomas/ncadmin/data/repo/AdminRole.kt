package ru.tomas.ncadmin.data.repo

import kotlinx.serialization.Serializable
import ru.tomas.ncadmin.data.Session

/**
 * Права учётной записи, под которой Orbit вошёл на сервер.
 *
 * Сами права проверяет Nextcloud: Provisioning API ограничивает администратора групп его
 * группами, делегированного администратора — пользователями без прав admin, а запись
 * параметров — ключами делегированных разделов настроек. Здесь роль нужна только интерфейсу,
 * чтобы не показывать действия, которые сервер всё равно отклонит.
 *
 * По умолчанию — полный администратор: так читаются аккаунты, сохранённые до версии 1.1.
 */
@Serializable
data class AdminRole(
    val isAdmin: Boolean = true,
    /** Делегировано управление пользователями (Администрирование → Права администрирования → Пользователи). */
    val isDelegatedAdmin: Boolean = false,
    /** Группы, которыми учётная запись управляет как администратор групп. */
    val subadminGroups: List<String> = emptyList(),
    /** Ключи appconfig делегированных разделов настроек: приложение → точные имена или /regex/. */
    val authorizedAppConfig: Map<String, List<String>> = emptyMap(),
) {
    /** Все пользователи и группы (кроме учётных записей admin). */
    val canManageAllUsers: Boolean get() = isAdmin || isDelegatedAdmin
    val canManageUsers: Boolean get() = canManageAllUsers || subadminGroups.isNotEmpty()
    /** Создание, переименование, удаление групп и назначение администраторов групп. */
    val canManageGroups: Boolean get() = canManageAllUsers
    val hasSettings: Boolean get() = isAdmin || authorizedAppConfig.isNotEmpty()
    val hasAnyRights: Boolean get() = canManageUsers || hasSettings
    val isLimited: Boolean get() = !isAdmin

    fun canAccessGroup(groupId: String): Boolean = canManageAllUsers || groupId in subadminGroups

    /** Можно ли менять ключ appconfig — по тем же правилам, что у Provisioning API. */
    fun canEditSetting(app: String, key: String): Boolean =
        isAdmin || authorizedAppConfig[app].orEmpty().any { rule -> ruleMatches(rule, key) }

    companion object {
        /** PHP-правило: точное имя ключа или /regex/flags (preg_match ищет совпадение в любом месте). */
        fun ruleMatches(rule: String, key: String): Boolean {
            if (rule == key) return true
            if (!rule.startsWith("/")) return false
            val end = rule.lastIndexOf('/')
            if (end <= 0) return false
            val options = buildSet {
                if ('i' in rule.substring(end + 1)) add(RegexOption.IGNORE_CASE)
            }
            return runCatching { Regex(rule.substring(1, end), options).containsMatchIn(key) }.getOrDefault(false)
        }
    }
}

/**
 * Права текущей учётной записи. С companion ncadmin_api ≥ 0.2.0 — полные сведения
 * (делегирование, разделы настроек); без него — по группам и subadmin из cloud/user.
 */
suspend fun Session.loadRole(me: ru.tomas.ncadmin.data.api.NcUser? = null): AdminRole {
    runCatching { companion.me() }.getOrNull()?.let { return it }
    val user = me ?: server.currentUser()
    return AdminRole(isAdmin = "admin" in user.groups, subadminGroups = user.subadmin)
}
