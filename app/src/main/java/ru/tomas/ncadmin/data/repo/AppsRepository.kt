package ru.tomas.ncadmin.data.repo

import kotlinx.serialization.json.JsonObject
import ru.tomas.ncadmin.L
import ru.tomas.ncadmin.R
import ru.tomas.ncadmin.data.api.OcsClient
import ru.tomas.ncadmin.data.api.OcsException
import ru.tomas.ncadmin.data.api.obj
import ru.tomas.ncadmin.data.api.str
import ru.tomas.ncadmin.data.api.strOr
import ru.tomas.ncadmin.data.api.stringList

data class NcApp(
    val id: String,
    val name: String,
    val version: String,
    val summary: String,
    val enabled: Boolean,
) {
    val isCore: Boolean get() = id in PROTECTED

    companion object {
        /** Приложения, выключение которых ломает сервер или сам клиент. */
        val PROTECTED = setOf(
            "provisioning_api", "settings", "files", "dav", "workflowengine", "oauth2",
            "twofactor_backupcodes", "cloud_federation_api", "federatedfilesharing", "lookup_server_connector",
            "theming", "viewer", "ncadmin_api",
        )
    }
}

/**
 * Provisioning API: приложения.
 * GET    /ocs/v2.php/cloud/apps?filter=enabled|disabled → data.apps [ids]
 * GET    /ocs/v2.php/cloud/apps/{id}                    → data {id,name,version,summary,…}
 * DELETE /ocs/v2.php/cloud/apps/{id}                    disable
 * Включение — через ncadmin_api: POST …/apps/{id}/enable, см. [AppsRepository.enable].
 */
class AppsRepository(private val ocs: OcsClient) {

    private val base = "/ocs/v2.php/cloud/apps"

    suspend fun ids(enabled: Boolean): List<String> =
        ocs.get(base, mapOf("filter" to if (enabled) "enabled" else "disabled")).obj()?.stringList("apps") ?: emptyList()

    suspend fun info(id: String, enabled: Boolean): NcApp {
        val d: JsonObject? = runCatching { ocs.get("$base/$id").obj() }.getOrNull()
        return NcApp(
            id = id,
            name = d?.str("name")?.ifBlank { null } ?: id,
            version = d?.strOr("version") ?: "",
            summary = d?.str("summary")?.ifBlank { null } ?: d?.str("description")?.lineSequence()?.firstOrNull().orEmpty(),
            enabled = enabled,
        )
    }

    /**
     * Включает приложение, которое уже есть на сервере. Provisioning API (Nextcloud 33+) принимает
     * для этого только пароль учётной записи, app-пароль получает 403, поэтому вызов идёт через
     * companion ≥ 0.3.0. Без него остаётся стандартный вызов: он проходит у учётных записей SSO.
     */
    suspend fun enable(id: String) {
        try {
            ocs.post("/ocs/v2.php/apps/ncadmin_api/api/v1/apps/$id/enable")
            return
        } catch (e: OcsException) {
            if (!e.isNotFound && e.ocsStatus != 998) throw e
        }
        try {
            ocs.post("$base/$id")
        } catch (e: OcsException) {
            throw if (e.isForbidden) OcsException(e.httpCode, e.ocsStatus, L.s(R.string.err_enable_companion)) else e
        }
    }

    suspend fun disable(id: String) { ocs.delete("$base/$id") }
}
