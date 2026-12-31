package com.gestao.metalmecanica;

import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.graphics.Bitmap;
import android.net.Uri;
import android.os.Bundle;
import android.print.PrintAttributes;
import android.print.PrintManager;
import android.view.View;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Button;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

import androidx.swiperefreshlayout.widget.SwipeRefreshLayout;

/** Mostra o sistema web (PHP) em tela cheia dentro do app. */
public class MainActivity extends Activity {

    static final String EXTRA_RECARREGAR = "recarregar";
    private static final int REQ_ARQUIVO = 10;

    private WebView web;
    private SwipeRefreshLayout atualizar;
    /** true quando o toque começou numa área da página que rola (menu lateral, janela aberta...). */
    private volatile boolean bloquearPuxar = false;
    private ProgressBar progresso;
    private View erro;
    private TextView erroTexto;
    private String base;
    private ValueCallback<Uri[]> callbackArquivo;

    @SuppressLint("SetJavaScriptEnabled")
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        base = Prefs.url(this);
        if (base.isEmpty()) {
            abrirConfig();
            finish();
            return;
        }

        setContentView(R.layout.activity_main);
        web = findViewById(R.id.web);
        progresso = findViewById(R.id.progresso);
        atualizar = findViewById(R.id.atualizar);
        erro = findViewById(R.id.erro);
        erroTexto = findViewById(R.id.erroTexto);

        Button tentar = findViewById(R.id.btnTentar);
        Button servidor = findViewById(R.id.btnServidor);
        tentar.setOnClickListener(v -> {
            erro.setVisibility(View.GONE);
            String atual = web.getUrl();
            web.loadUrl(atual != null && Prefs.mesmoServidor(base, atual) ? atual : base);
        });
        servidor.setOnClickListener(v -> abrirConfig());

        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setLoadWithOverviewMode(true);
        s.setUseWideViewPort(true);
        s.setBuiltInZoomControls(true);
        s.setDisplayZoomControls(false);
        s.setSupportMultipleWindows(false); // links target="_blank" abrem no próprio app
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(false);
        s.setMediaPlaybackRequiresUserGesture(true);
        // Velocidade: usa o cache (CSS/JS/fontes ficam guardados no celular) e
        // desenha a página antes de aparecer na tela.
        s.setCacheMode(WebSettings.LOAD_DEFAULT);
        s.setOffscreenPreRaster(true);

        CookieManager cm = CookieManager.getInstance();
        cm.setAcceptCookie(true);
        cm.setAcceptThirdPartyCookies(web, false);

        // Usado pelo botão "PDF / Imprimir" dos relatórios.
        web.addJavascriptInterface(new Ponte(), "AndroidApp");

        // Puxar para atualizar (só quando a página está no topo e o toque não é numa área que rola).
        atualizar.setColorSchemeResources(R.color.primaria);
        atualizar.setProgressBackgroundColorSchemeResource(R.color.dourado);
        atualizar.setOnChildScrollUpCallback((pai, filho) -> bloquearPuxar || web.getScrollY() > 0);
        atualizar.setOnRefreshListener(() -> {
            erro.setVisibility(View.GONE);
            web.reload();
        });

        web.setWebViewClient(new Cliente());
        web.setWebChromeClient(new Chrome());
        web.setDownloadListener((url, userAgent, contentDisposition, mimeType, tamanho) -> {
            if (!Prefs.mesmoServidor(base, url)) { abrirFora(Uri.parse(url)); return; }
            String nome = URLUtil.guessFileName(url, contentDisposition, mimeType);
            Baixador.baixar(this, url, userAgent, CookieManager.getInstance().getCookie(url), nome, mimeType);
        });

        avisarWebViewAntigo(s.getUserAgentString());

        if (savedInstanceState != null) {
            web.restoreState(savedInstanceState);
        } else {
            web.loadUrl(base);
        }
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        if (intent.getBooleanExtra(EXTRA_RECARREGAR, false) && web != null) {
            base = Prefs.url(this);
            erro.setVisibility(View.GONE);
            web.clearHistory();
            web.loadUrl(base);
        }
    }

    @Override
    protected void onSaveInstanceState(Bundle out) {
        super.onSaveInstanceState(out);
        if (web != null) web.saveState(out);
    }

    @Override
    protected void onPause() {
        super.onPause();
        CookieManager.getInstance().flush();
    }

    @Override
    protected void onDestroy() {
        if (web != null) {
            web.destroy();
            web = null;
        }
        super.onDestroy();
    }

    @SuppressWarnings("deprecation")
    @Override
    public void onBackPressed() {
        if (web != null && erro.getVisibility() != View.VISIBLE && web.canGoBack()) {
            web.goBack();
            return;
        }
        new AlertDialog.Builder(this)
                .setTitle(R.string.app_name)
                .setItems(new CharSequence[]{"Recarregar página", "Alterar endereço do servidor", "Sair do app", "Cancelar"},
                        (d, qual) -> {
                            if (qual == 0) { erro.setVisibility(View.GONE); web.reload(); }
                            else if (qual == 1) abrirConfig();
                            else if (qual == 2) finish();
                        })
                .show();
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode == REQ_ARQUIVO && callbackArquivo != null) {
            callbackArquivo.onReceiveValue(WebChromeClient.FileChooserParams.parseResult(resultCode, data));
            callbackArquivo = null;
        }
    }

    /**
     * O sistema usa Bootstrap 5 e Chart.js 4, que precisam de um WebView/Chrome
     * recente (versão 80 ou mais). Em aparelhos com o componente desatualizado o
     * menu e os gráficos não funcionam, então o usuário é avisado.
     */
    private void avisarWebViewAntigo(String userAgent) {
        java.util.regex.Matcher m = java.util.regex.Pattern.compile("Chrome/(\\d+)").matcher(String.valueOf(userAgent));
        if (!m.find()) return;
        int versao;
        try { versao = Integer.parseInt(m.group(1)); } catch (NumberFormatException e) { return; }
        if (versao >= 80) return;
        new AlertDialog.Builder(this)
                .setTitle("Atualize o \"Android System WebView\"")
                .setMessage("Este celular está com o componente de páginas desatualizado (versão " + versao
                        + "). Menus e gráficos podem não funcionar.\n\nAbra a Play Store e atualize "
                        + "\"Android System WebView\" e \"Google Chrome\".")
                .setPositiveButton("Abrir Play Store", (d, w) -> abrirFora(
                        Uri.parse("market://details?id=com.google.android.webview")))
                .setNegativeButton("Agora não", null)
                .show();
    }

    /**
     * Avisa o app quando o dedo toca numa parte da página que rola (ex.: lista do
     * menu lateral) ou quando o menu/janela está aberto, para o "puxar para
     * atualizar" não atrapalhar a rolagem.
     */
    private static final String JS_TOQUE = "(function(){if(window.__itsToque)return;window.__itsToque=1;"
            + "function rola(el){for(;el&&el!==document.body&&el!==document.documentElement;el=el.parentElement){"
            + "var o=getComputedStyle(el).overflowY;if((o==='auto'||o==='scroll')&&el.scrollHeight>el.clientHeight)return true;}return false;}"
            + "document.addEventListener('touchstart',function(e){var aberto=!!document.querySelector('.offcanvas.show,.offcanvas.showing,.modal.show');"
            + "AndroidApp.bloquearAtualizar(aberto||rola(e.target));},{passive:true,capture:true});})();";

    private void abrirConfig() {
        startActivity(new Intent(this, ConfigActivity.class));
    }

    private void abrirFora(Uri uri) {
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, uri));
        } catch (ActivityNotFoundException e) {
            Toast.makeText(this, "Nenhum app para abrir este link.", Toast.LENGTH_SHORT).show();
        }
    }

    private void imprimirPagina() {
        if (web == null) return;
        String atual = web.getUrl();
        if (!Prefs.mesmoServidor(base, atual)) return;
        PrintManager pm = (PrintManager) getSystemService(PRINT_SERVICE);
        String titulo = web.getTitle() == null ? "Relatorio" : web.getTitle();
        pm.print(titulo, web.createPrintDocumentAdapter(titulo),
                new PrintAttributes.Builder().setMediaSize(PrintAttributes.MediaSize.ISO_A4).build());
    }

    /** Objeto acessível pelo JavaScript das páginas do sistema. */
    private class Ponte {
        @JavascriptInterface
        public void bloquearAtualizar(boolean bloquear) {
            bloquearPuxar = bloquear;
        }

        @JavascriptInterface
        public void imprimir() {
            runOnUiThread(MainActivity.this::imprimirPagina);
        }
    }

    private class Cliente extends WebViewClient {
        @Override
        public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest req) {
            Uri uri = req.getUrl();
            String esquema = uri.getScheme() == null ? "" : uri.getScheme();
            if ((esquema.equals("http") || esquema.equals("https")) && Prefs.mesmoServidor(base, uri.toString())) {
                return false; // páginas do próprio sistema ficam no app
            }
            abrirFora(uri); // outros sites, tel:, mailto: etc.
            return true;
        }

        @Override
        public void onPageStarted(WebView view, String url, Bitmap favicon) {
            bloquearPuxar = false;
            progresso.setProgress(0);
            progresso.setVisibility(View.VISIBLE);
        }

        @Override
        public void onPageFinished(WebView view, String url) {
            progresso.setVisibility(View.GONE);
            atualizar.setRefreshing(false);
            if (Prefs.mesmoServidor(base, url)) view.evaluateJavascript(JS_TOQUE, null);
            CookieManager.getInstance().flush();
        }

        @Override
        public void onReceivedError(WebView view, WebResourceRequest req, WebResourceError err) {
            if (!req.isForMainFrame()) return;
            atualizar.setRefreshing(false);
            progresso.setVisibility(View.GONE);
            erroTexto.setText("Endereço: " + base + "\n\n" + err.getDescription()
                    + "\n\nVerifique: PC ligado, XAMPP com Apache e MySQL iniciados, "
                    + "celular no mesmo Wi-Fi e firewall do Windows liberado para o Apache.");
            erro.setVisibility(View.VISIBLE);
        }
    }

    private class Chrome extends WebChromeClient {
        @Override
        public void onProgressChanged(WebView view, int p) {
            progresso.setProgress(p);
        }

        @Override
        public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
            if (callbackArquivo != null) callbackArquivo.onReceiveValue(null);
            callbackArquivo = callback;
            Intent i = params.createIntent();
            i.addCategory(Intent.CATEGORY_OPENABLE);
            if (params.getAcceptTypes() != null && params.getAcceptTypes().length > 0) {
                // O campo do certificado aceita PDF e imagens.
                i.setType("*/*");
                i.putExtra(Intent.EXTRA_MIME_TYPES, new String[]{"application/pdf", "image/jpeg", "image/png"});
            }
            try {
                startActivityForResult(i, REQ_ARQUIVO);
            } catch (ActivityNotFoundException e) {
                callbackArquivo = null;
                Toast.makeText(MainActivity.this, "Nenhum app para escolher arquivos.", Toast.LENGTH_SHORT).show();
                return false;
            }
            return true;
        }
    }
}
