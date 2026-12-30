package com.gestao.metalmecanica;

import android.content.Context;
import android.content.SharedPreferences;
import android.net.Uri;

/** Guarda o endereço do servidor do sistema. */
final class Prefs {
    private static final String ARQ = "config";
    private static final String CHAVE_URL = "url_servidor";

    private Prefs() {}

    static String url(Context c) {
        return c.getSharedPreferences(ARQ, Context.MODE_PRIVATE).getString(CHAVE_URL, "");
    }

    static void salvarUrl(Context c, String url) {
        SharedPreferences.Editor ed = c.getSharedPreferences(ARQ, Context.MODE_PRIVATE).edit();
        ed.putString(CHAVE_URL, url);
        ed.apply();
    }

    /**
     * Normaliza o que o usuário digitou: acrescenta http:// se faltar e a barra final.
     * Retorna null se não for um endereço http(s) válido.
     */
    static String normalizar(String bruto) {
        if (bruto == null) return null;
        String s = bruto.trim();
        if (s.isEmpty()) return null;
        if (!s.matches("(?i)^https?://.*")) s = "http://" + s;
        Uri u = Uri.parse(s);
        String esquema = u.getScheme() == null ? "" : u.getScheme().toLowerCase();
        if (!esquema.equals("http") && !esquema.equals("https")) return null;
        if (u.getHost() == null || u.getHost().isEmpty()) return null;
        // Se o usuário colou o endereço de uma página (ex.: .../login.php), fica só a pasta.
        String caminho = u.getPath() == null ? "" : u.getPath();
        if (caminho.toLowerCase().endsWith(".php")) {
            caminho = caminho.substring(0, caminho.lastIndexOf('/') + 1);
        }
        if (!caminho.endsWith("/")) caminho = caminho + "/";
        return u.buildUpon().path(caminho).query(null).fragment(null).build().toString();
    }

    /** true se a URL pertence ao mesmo servidor (esquema, host e porta) configurado. */
    static boolean mesmoServidor(String base, String url) {
        if (base == null || url == null) return false;
        Uri b = Uri.parse(base);
        Uri u = Uri.parse(url);
        if (b.getHost() == null || u.getHost() == null) return false;
        return b.getHost().equalsIgnoreCase(u.getHost())
                && porta(b) == porta(u)
                && String.valueOf(b.getScheme()).equalsIgnoreCase(String.valueOf(u.getScheme()));
    }

    private static int porta(Uri u) {
        if (u.getPort() != -1) return u.getPort();
        return "https".equalsIgnoreCase(u.getScheme()) ? 443 : 80;
    }
}
