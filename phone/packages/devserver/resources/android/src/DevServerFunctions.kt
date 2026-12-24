package com.bootbox.plugins.devserver

import android.database.Cursor
import android.database.sqlite.SQLiteDatabase
import android.util.Log
import androidx.fragment.app.FragmentActivity
import com.nativephp.mobile.bridge.BridgeFunction
import org.json.JSONArray
import org.json.JSONObject
import java.io.BufferedReader
import java.io.InputStreamReader
import java.io.OutputStream
import java.net.Inet4Address
import java.net.NetworkInterface
import java.net.ServerSocket
import java.net.Socket
import java.net.URLDecoder
import java.net.URLEncoder
import java.security.SecureRandom
import java.util.concurrent.Executors

/**
 * DEBUG BUILDS ONLY. A read-only viewer of the app's SQLite database for a computer's browser:
 *
 *   adb forward tcp:8765 tcp:8765   then   http://localhost:8765        (or http://<the phone's Wi-Fi address>:8765)
 *
 * The app shows a 6-digit code (Profile › This phone › Database viewer); the browser asks for it once and then keeps a
 * random session cookie. Every page is a SELECT on a read-only connection: tables, rows with search and pages, one row.
 * In local_records (the phone's generic store) a module's records are shown with their JSON fields as columns.
 * The plugin is compiled into the app only when NativeServiceProvider lists it, which it does only when APP_DEBUG=true.
 */
object DevServerFunctions {
    private const val TAG = "BootboxDevServer"
    private const val PAGE = 50

    @Volatile private var server: ServerSocket? = null
    @Volatile private var dbPath: String = ""
    @Volatile private var code: String = ""
    private val sessions = java.util.Collections.synchronizedSet(mutableSetOf<String>())
    private val pool = Executors.newFixedThreadPool(4)

    class Start(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val db = parameters["db"] as? String ?: return mapOf("error" to "no database path")
            val pin = parameters["code"] as? String ?: return mapOf("error" to "no code")
            val port = (parameters["port"] as? Number)?.toInt() ?: 8765
            dbPath = db
            code = pin
            sessions.clear()
            if (server == null || server!!.isClosed) {
                try {
                    val socket = ServerSocket(port)
                    server = socket
                    Thread({ accept(socket) }, TAG).apply { isDaemon = true }.start()
                } catch (e: Exception) {
                    return mapOf("error" to (e.message ?: "could not listen on $port"))
                }
            }
            return mapOf("port" to port, "addresses" to addresses())
        }
    }

    class Stop(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            try { server?.close() } catch (_: Exception) {}
            server = null
            sessions.clear()
            return mapOf("stopped" to true)
        }
    }

    private fun addresses(): List<String> = try {
        NetworkInterface.getNetworkInterfaces().toList().filter { it.isUp && !it.isLoopback }
            .flatMap { it.inetAddresses.toList() }.filterIsInstance<Inet4Address>().map { it.hostAddress ?: "" }.filter { it.isNotEmpty() }
    } catch (_: Exception) { emptyList() }

    private fun accept(socket: ServerSocket) {
        while (!socket.isClosed) {
            val client = try { socket.accept() } catch (_: Exception) { break }
            pool.execute { try { serve(client) } catch (e: Exception) { Log.w(TAG, "request failed: ${e.message}") } finally { try { client.close() } catch (_: Exception) {} } }
        }
    }

    private class Request(val method: String, val path: String, val query: Map<String, String>, val cookies: Map<String, String>, val form: Map<String, String>)

    private fun parse(socket: Socket): Request? {
        val reader = BufferedReader(InputStreamReader(socket.getInputStream(), Charsets.UTF_8))
        val line = reader.readLine() ?: return null
        val parts = line.split(" ")
        if (parts.size < 2) return null
        val headers = mutableMapOf<String, String>()
        while (true) {
            val h = reader.readLine() ?: break
            if (h.isEmpty()) break
            val i = h.indexOf(':')
            if (i > 0) headers[h.substring(0, i).trim().lowercase()] = h.substring(i + 1).trim()
        }
        val length = headers["content-length"]?.toIntOrNull()?.coerceAtMost(4096) ?: 0
        val body = if (length > 0) CharArray(length).also { var read = 0; while (read < length) { val n = reader.read(it, read, length - read); if (n < 0) break; read += n } }.concatToString() else ""
        val target = parts[1]
        val q = target.substringAfter('?', "")
        val cookies = (headers["cookie"] ?: "").split(';').mapNotNull { c -> c.trim().split('=', limit = 2).takeIf { it.size == 2 }?.let { it[0] to it[1] } }.toMap()
        return Request(parts[0], URLDecoder.decode(target.substringBefore('?'), "UTF-8"), form(q), cookies, form(body))
    }

    private fun form(s: String): Map<String, String> = s.split('&').filter { it.contains('=') }.associate {
        val (k, v) = it.split('=', limit = 2)
        URLDecoder.decode(k, "UTF-8") to URLDecoder.decode(v, "UTF-8")
    }

    private fun serve(socket: Socket) {
        val req = parse(socket) ?: return
        val out = socket.getOutputStream()
        val signedIn = req.cookies["bbdb"]?.let { sessions.contains(it) } == true
        if (req.method == "POST" && req.path == "/login") {
            if (code.isNotEmpty() && req.form["code"] == code) {
                val token = ByteArray(24).also { SecureRandom().nextBytes(it) }.joinToString("") { "%02x".format(it) }
                sessions.add(token)
                return respond(out, 303, "", mapOf("Location" to "/", "Set-Cookie" to "bbdb=$token; HttpOnly; SameSite=Strict; Path=/"))
            }
            return respond(out, 200, page("Database viewer", login("That code is not the one the app shows.")))
        }
        if (!signedIn) return respond(out, 200, page("Database viewer", login(null)))

        val db = try { SQLiteDatabase.openDatabase(dbPath, null, SQLiteDatabase.OPEN_READONLY) } catch (e: Exception) {
            return respond(out, 500, page("Database viewer", "<p class=err>Cannot open ${esc(dbPath)}: ${esc(e.message ?: "")}</p>"))
        }
        try {
            val tables = tables(db)
            val segs = req.path.trim('/').split('/').filter { it.isNotEmpty() }
            when {
                segs.isEmpty() -> respond(out, 200, page("Tables", tablesPage(db, tables)))
                segs[0] == "t" && segs.size == 2 && segs[1] in tables -> respond(out, 200, page(segs[1], rowsPage(db, segs[1], req.query)))
                segs[0] == "t" && segs.size == 3 && segs[1] in tables -> respond(out, 200, page(segs[1], rowPage(db, segs[1], segs[2])))
                else -> respond(out, 404, page("Not found", "<p>No such page. <a href='/'>Tables</a></p>"))
            }
        } finally {
            db.close()
        }
    }

    private fun tables(db: SQLiteDatabase): List<String> =
        db.rawQuery("select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name", null).use { c -> buildList { while (c.moveToNext()) add(c.getString(0)) } }

    private fun q(name: String) = "\"" + name.replace("\"", "\"\"") + "\""

    private fun count(db: SQLiteDatabase, table: String, where: String = "", args: Array<String> = emptyArray()): Long =
        db.rawQuery("select count(*) from ${q(table)} $where", args).use { c -> if (c.moveToFirst()) c.getLong(0) else 0 }

    private fun columns(db: SQLiteDatabase, table: String): List<String> =
        db.rawQuery("pragma table_info(${q(table)})", null).use { c -> buildList { while (c.moveToNext()) add(c.getString(1)) } }

    private fun tablesPage(db: SQLiteDatabase, tables: List<String>): String = buildString {
        append("<p class=muted>${esc(dbPath)} · read-only</p><table><tr><th>Table</th><th>Rows</th></tr>")
        for (t in tables) append("<tr><td><a href='/t/${url(t)}'>${esc(t)}</a></td><td class=num>${count(db, t)}</td></tr>")
        append("</table>")
        if ("local_records" in tables) {
            append("<h2>The phone's store, by module</h2><table><tr><th>Module</th><th>Records</th></tr>")
            db.rawQuery("select module, count(*) from local_records group by module order by module", null).use { c ->
                while (c.moveToNext()) append("<tr><td><a href='/t/local_records?module=${url(c.getString(0))}'>${esc(c.getString(0))}</a></td><td class=num>${c.getLong(1)}</td></tr>")
            }
            append("</table>")
        }
    }

    private fun rowsPage(db: SQLiteDatabase, table: String, query: Map<String, String>): String {
        val cols = columns(db, table)
        val search = query["q"].orEmpty()
        val module = if (table == "local_records") query["module"].orEmpty() else ""
        val page = (query["page"]?.toIntOrNull() ?: 1).coerceAtLeast(1)
        val clauses = mutableListOf<String>()
        val args = mutableListOf<String>()
        if (search.isNotEmpty()) { clauses += "(" + cols.joinToString(" or ") { "cast(${q(it)} as text) like ?" } + ")"; cols.forEach { _ -> args += "%$search%" } }
        if (module.isNotEmpty()) { clauses += "module = ?"; args += module }
        val where = if (clauses.isEmpty()) "" else "where " + clauses.joinToString(" and ")
        val total = count(db, table, where, args.toTypedArray())
        val rows = db.rawQuery("select rowid as _rowid_, * from ${q(table)} $where limit $PAGE offset ${(page - 1) * PAGE}", args.toTypedArray()).use { c -> read(c) }
        // a module's records: their JSON fields become columns
        val jsonKeys = if (module.isNotEmpty()) rows.flatMap { r -> (r["data"]?.let { runCatching { JSONObject(it).keys().asSequence().toList() }.getOrNull() } ?: emptyList()) }.distinct() else emptyList()
        val shown = if (jsonKeys.isNotEmpty()) listOf("id", "version") + jsonKeys.filter { it != "uuid" && it != "version" } else cols
        return buildString {
            append("<p><a href='/'>Tables</a> › ${esc(table)}${if (module.isNotEmpty()) " › " + esc(module) else ""} · $total rows</p>")
            append("<form><input name=q value='${esc(search)}' placeholder='Search every column'>${if (module.isNotEmpty()) "<input type=hidden name=module value='${esc(module)}'>" else ""}<button>Search</button></form>")
            append("<div class=scroll><table><tr>${shown.joinToString("") { "<th>${esc(it)}</th>" }}</tr>")
            for (r in rows) {
                val json = if (jsonKeys.isNotEmpty()) runCatching { JSONObject(r["data"] ?: "{}") }.getOrNull() else null
                append("<tr>")
                shown.forEachIndexed { i, col ->
                    val v = if (json != null && col !in setOf("id", "version")) json.opt(col)?.let { if (it == JSONObject.NULL) null else it.toString() } else r[col]
                    val cell = esc(short(v))
                    append(if (i == 0) "<td><a href='/t/${url(table)}/${r["_rowid_"]}'>$cell</a></td>" else "<td>$cell</td>")
                }
                append("</tr>")
            }
            append("</table></div>")
            val last = ((total + PAGE - 1) / PAGE).coerceAtLeast(1)
            append("<p>Page $page of $last ")
            val base = "/t/${url(table)}?q=${url(search)}${if (module.isNotEmpty()) "&module=" + url(module) else ""}"
            if (page > 1) append("<a href='$base&page=${page - 1}'>‹ Previous</a> ")
            if (page < last) append("<a href='$base&page=${page + 1}'>Next ›</a>")
            append("</p>")
        }
    }

    private fun rowPage(db: SQLiteDatabase, table: String, rowid: String): String {
        val id = rowid.toLongOrNull() ?: return "<p>Not a row.</p>"
        val row = db.rawQuery("select * from ${q(table)} where rowid = ?", arrayOf(id.toString())).use { c -> read(c).firstOrNull() } ?: return "<p>No such row.</p>"
        return buildString {
            append("<p><a href='/'>Tables</a> › <a href='/t/${url(table)}'>${esc(table)}</a> › row $id</p><table>")
            for ((k, v) in row) append("<tr><th>${esc(k)}</th><td><pre>${esc(pretty(v))}</pre></td></tr>")
            append("</table>")
        }
    }

    private fun read(c: Cursor): List<Map<String, String?>> = buildList {
        while (c.moveToNext()) add((0 until c.columnCount).associate { i ->
            c.getColumnName(i) to when (c.getType(i)) { Cursor.FIELD_TYPE_NULL -> null; Cursor.FIELD_TYPE_BLOB -> "(${c.getBlob(i).size} bytes)"; else -> c.getString(i) }
        })
    }

    private fun pretty(v: String?): String {
        if (v == null) return "NULL"
        val t = v.trim()
        return when {
            t.startsWith("{") -> runCatching { JSONObject(t).toString(2) }.getOrDefault(v)
            t.startsWith("[") -> runCatching { JSONArray(t).toString(2) }.getOrDefault(v)
            else -> v
        }
    }

    private fun short(v: String?): String = when { v == null -> "NULL"; v.length > 80 -> v.take(80) + "…"; else -> v }
    private fun esc(s: String): String = s.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;").replace("\"", "&quot;").replace("'", "&#39;")
    private fun url(s: String): String = URLEncoder.encode(s, "UTF-8")

    private fun login(error: String?): String =
        "<p>Enter the code the app shows (Profile › This phone › Database viewer).</p>" +
            (error?.let { "<p class=err>${esc(it)}</p>" } ?: "") +
            "<form method=post action='/login'><input name=code inputmode=numeric autocomplete=one-time-code autofocus><button>Open</button></form>"

    private fun page(title: String, body: String): String = """<!doctype html><html><head><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1">
<title>${esc(title)} · database viewer</title><style>
body{font:14px system-ui,sans-serif;margin:16px;color:#111;background:#fff}h1{font-size:18px}h2{font-size:15px;margin-top:24px}
table{border-collapse:collapse;margin:8px 0}th,td{border:1px solid #ddd;padding:4px 8px;text-align:left;vertical-align:top}th{background:#f5f5f5}
.num{text-align:right}.muted{color:#666}.err{color:#b00}.scroll{overflow-x:auto}pre{margin:0;white-space:pre-wrap;word-break:break-word}
input{padding:6px;margin-right:6px}@media (prefers-color-scheme:dark){body{background:#111;color:#eee}th{background:#222}th,td{border-color:#333}a{color:#8ab4f8}}
</style></head><body><h1>${esc(title)} <small class=muted>debug build · read-only</small></h1>$body</body></html>"""

    private fun respond(out: OutputStream, status: Int, body: String, headers: Map<String, String> = emptyMap()) {
        val bytes = body.toByteArray(Charsets.UTF_8)
        val reason = mapOf(200 to "OK", 303 to "See Other", 404 to "Not Found", 500 to "Internal Server Error")[status] ?: "OK"
        val head = StringBuilder("HTTP/1.1 $status $reason\r\nContent-Type: text/html; charset=utf-8\r\nContent-Length: ${bytes.size}\r\nCache-Control: no-store\r\nX-Frame-Options: DENY\r\nConnection: close\r\n")
        headers.forEach { (k, v) -> head.append("$k: $v\r\n") }
        head.append("\r\n")
        out.write(head.toString().toByteArray(Charsets.UTF_8))
        out.write(bytes)
        out.flush()
    }
}
