package com.gestao.metalmecanica;

import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.ContentResolver;
import android.content.ContentValues;
import android.content.Intent;
import android.net.Uri;
import android.os.Build;
import android.os.Environment;
import android.provider.MediaStore;
import android.webkit.MimeTypeMap;
import android.widget.Toast;

import java.io.File;
import java.io.FileOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;

/**
 * Baixa arquivos do sistema (Excel/CSV dos relatórios, certificados) usando o
 * cookie da sessão logada, salva em Downloads e abre com o app adequado.
 */
final class Baixador {
    private Baixador() {}

    static void baixar(Activity act, String url, String userAgent, String cookie, String nome, String mime) {
        Toast.makeText(act, "Baixando " + nome + "...", Toast.LENGTH_SHORT).show();
        new Thread(() -> {
            HttpURLConnection con = null;
            try {
                con = (HttpURLConnection) new URL(url).openConnection();
                con.setConnectTimeout(8000);
                con.setReadTimeout(30000);
                if (userAgent != null) con.setRequestProperty("User-Agent", userAgent);
                if (cookie != null) con.setRequestProperty("Cookie", cookie);
                int codigo = con.getResponseCode();
                if (codigo != 200) throw new java.io.IOException("código HTTP " + codigo);

                String tipo = con.getContentType();
                if (tipo != null && tipo.contains(";")) tipo = tipo.substring(0, tipo.indexOf(';')).trim();
                if (tipo == null || tipo.isEmpty()) tipo = mime;
                if (tipo == null || tipo.isEmpty()) {
                    String ext = MimeTypeMap.getFileExtensionFromUrl(nome);
                    tipo = MimeTypeMap.getSingleton().getMimeTypeFromExtension(ext);
                }
                if (tipo == null) tipo = "application/octet-stream";

                Uri destino;
                try (InputStream in = con.getInputStream()) {
                    destino = salvar(act, in, nome, tipo);
                }
                final String tipoFinal = tipo;
                act.runOnUiThread(() -> abrir(act, destino, tipoFinal, nome));
            } catch (Exception e) {
                act.runOnUiThread(() -> Toast.makeText(act,
                        "Falha ao baixar: " + e.getMessage(), Toast.LENGTH_LONG).show());
            } finally {
                if (con != null) con.disconnect();
            }
        }).start();
    }

    private static Uri salvar(Activity act, InputStream in, String nome, String tipo) throws java.io.IOException {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            ContentResolver cr = act.getContentResolver();
            ContentValues v = new ContentValues();
            v.put(MediaStore.Downloads.DISPLAY_NAME, nome);
            v.put(MediaStore.Downloads.MIME_TYPE, tipo);
            v.put(MediaStore.Downloads.IS_PENDING, 1);
            Uri uri = cr.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, v);
            if (uri == null) throw new java.io.IOException("não foi possível criar o arquivo");
            try (OutputStream out = cr.openOutputStream(uri)) {
                if (out == null) throw new java.io.IOException("não foi possível gravar o arquivo");
                copiar(in, out);
            } catch (java.io.IOException e) {
                cr.delete(uri, null, null);
                throw e;
            }
            v.clear();
            v.put(MediaStore.Downloads.IS_PENDING, 0);
            cr.update(uri, v, null, null);
            return uri;
        }
        File pasta = act.getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS);
        if (pasta == null) throw new java.io.IOException("armazenamento indisponível");
        if (!pasta.exists() && !pasta.mkdirs()) throw new java.io.IOException("não foi possível criar a pasta");
        File arq = new File(pasta, nome);
        try (OutputStream out = new FileOutputStream(arq)) {
            copiar(in, out);
        }
        return ArquivosProvider.uriPara(act, arq);
    }

    private static void copiar(InputStream in, OutputStream out) throws java.io.IOException {
        byte[] buf = new byte[16 * 1024];
        int n;
        while ((n = in.read(buf)) > 0) out.write(buf, 0, n);
    }

    private static void abrir(Activity act, Uri uri, String tipo, String nome) {
        Intent i = new Intent(Intent.ACTION_VIEW);
        i.setDataAndType(uri, tipo);
        i.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
        if (act.getPackageManager().queryIntentActivities(i, 0).isEmpty()) {
            Toast.makeText(act, nome + " salvo na pasta Downloads. Instale um app que abra este tipo de arquivo "
                    + "(ex.: Planilhas Google ou Excel).", Toast.LENGTH_LONG).show();
            return;
        }
        Toast.makeText(act, nome + " salvo na pasta Downloads.", Toast.LENGTH_SHORT).show();
        try {
            act.startActivity(Intent.createChooser(i, "Abrir " + nome));
        } catch (ActivityNotFoundException e) {
            Toast.makeText(act, nome + " salvo em Downloads.", Toast.LENGTH_LONG).show();
        }
    }
}
