package com.gestao.metalmecanica;

import android.content.ContentProvider;
import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.MatrixCursor;
import android.net.Uri;
import android.os.Environment;
import android.os.ParcelFileDescriptor;
import android.provider.OpenableColumns;
import android.webkit.MimeTypeMap;

import java.io.File;
import java.io.FileNotFoundException;
import java.io.IOException;

/**
 * Compartilha (somente leitura) os arquivos baixados pelo app com o app que vai
 * abri-los (Excel, leitor de PDF...). Usado apenas no Android 7 a 9; do 10 em
 * diante os arquivos vão direto para a pasta Downloads.
 */
public class ArquivosProvider extends ContentProvider {

    static Uri uriPara(Context c, File arq) {
        return new Uri.Builder().scheme("content")
                .authority(c.getPackageName() + ".arquivos")
                .appendPath(arq.getName()).build();
    }

    private File arquivo(Uri uri) throws FileNotFoundException {
        Context c = getContext();
        File pasta = c == null ? null : c.getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS);
        String nome = uri.getLastPathSegment();
        if (pasta == null || nome == null || nome.contains("/") || nome.equals("..")) {
            throw new FileNotFoundException();
        }
        File f = new File(pasta, nome);
        try {
            if (!f.getCanonicalPath().startsWith(pasta.getCanonicalPath() + File.separator) || !f.isFile()) {
                throw new FileNotFoundException();
            }
        } catch (IOException e) {
            throw new FileNotFoundException();
        }
        return f;
    }

    @Override
    public boolean onCreate() {
        return true;
    }

    @Override
    public ParcelFileDescriptor openFile(Uri uri, String mode) throws FileNotFoundException {
        if (!"r".equals(mode)) throw new SecurityException("somente leitura");
        return ParcelFileDescriptor.open(arquivo(uri), ParcelFileDescriptor.MODE_READ_ONLY);
    }

    @Override
    public String getType(Uri uri) {
        String ext = MimeTypeMap.getFileExtensionFromUrl(uri.getLastPathSegment());
        String tipo = MimeTypeMap.getSingleton().getMimeTypeFromExtension(ext == null ? "" : ext.toLowerCase());
        return tipo == null ? "application/octet-stream" : tipo;
    }

    @Override
    public Cursor query(Uri uri, String[] proj, String sel, String[] args, String ordem) {
        try {
            File f = arquivo(uri);
            MatrixCursor c = new MatrixCursor(new String[]{OpenableColumns.DISPLAY_NAME, OpenableColumns.SIZE});
            c.addRow(new Object[]{f.getName(), f.length()});
            return c;
        } catch (FileNotFoundException e) {
            return null;
        }
    }

    @Override
    public Uri insert(Uri uri, ContentValues v) { throw new UnsupportedOperationException(); }

    @Override
    public int delete(Uri uri, String s, String[] a) { throw new UnsupportedOperationException(); }

    @Override
    public int update(Uri uri, ContentValues v, String s, String[] a) { throw new UnsupportedOperationException(); }
}
