package com.gestao.metalmecanica;

import android.app.Activity;
import android.content.Intent;
import android.graphics.Color;
import android.os.Bundle;
import android.view.inputmethod.EditorInfo;
import android.widget.Button;
import android.widget.EditText;
import android.widget.TextView;

import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;

/** Tela para informar o endereço do servidor (IP do PC com XAMPP). */
public class ConfigActivity extends Activity {

    private EditText campo;
    private TextView status;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_config);

        campo = findViewById(R.id.endereco);
        status = findViewById(R.id.status);
        Button testar = findViewById(R.id.btnTestar);
        Button salvar = findViewById(R.id.btnSalvar);

        campo.setText(Prefs.url(this));
        campo.setSelection(campo.getText().length());

        testar.setOnClickListener(v -> testar(false));
        salvar.setOnClickListener(v -> testar(true));
        campo.setOnEditorActionListener((v, acao, ev) -> {
            if (acao == EditorInfo.IME_ACTION_GO) { testar(true); return true; }
            return false;
        });
    }

    /** Testa se o endereço responde com a tela de login do sistema; se ok e salvar=true, abre. */
    private void testar(boolean salvarSeOk) {
        final String url = Prefs.normalizar(campo.getText().toString());
        if (url == null) {
            mostrar("Endereço inválido. Exemplo: http://192.168.0.10/gestao_metalmecanica/", false);
            return;
        }
        campo.setText(url);
        mostrar("Testando " + url + " ...", true);

        new Thread(() -> {
            String erro = null;
            HttpURLConnection con = null;
            try {
                con = (HttpURLConnection) new URL(url + "login.php").openConnection();
                con.setConnectTimeout(5000);
                con.setReadTimeout(8000);
                con.setInstanceFollowRedirects(true);
                int codigo = con.getResponseCode();
                if (codigo != 200) {
                    erro = "O servidor respondeu com código " + codigo
                            + ". Confira o nome da pasta (ex.: /gestao_metalmecanica/).";
                } else {
                    String html = lerInicio(con.getInputStream());
                    if (!html.contains("name=\"senha\"")) {
                        erro = "O endereço responde, mas não parece ser o sistema. Confira a pasta.";
                    }
                }
            } catch (Exception e) {
                erro = "Não conectou: " + e.getClass().getSimpleName()
                        + ". Verifique se o PC está ligado, o XAMPP (Apache e MySQL) iniciado, "
                        + "o celular no mesmo Wi-Fi e o firewall do Windows liberado para o Apache.";
            } finally {
                if (con != null) con.disconnect();
            }

            final String erroFinal = erro;
            runOnUiThread(() -> {
                if (erroFinal != null) {
                    mostrar(erroFinal, false);
                    return;
                }
                mostrar("Conectado com sucesso.", true);
                if (salvarSeOk) {
                    Prefs.salvarUrl(this, url);
                    Intent i = new Intent(this, MainActivity.class);
                    i.addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_NEW_TASK);
                    i.putExtra(MainActivity.EXTRA_RECARREGAR, true);
                    startActivity(i);
                    finish();
                }
            });
        }).start();
    }

    private static String lerInicio(InputStream in) throws java.io.IOException {
        byte[] buf = new byte[64 * 1024];
        int total = 0, n;
        while (total < buf.length && (n = in.read(buf, total, buf.length - total)) > 0) total += n;
        in.close();
        return new String(buf, 0, total, StandardCharsets.UTF_8);
    }

    private void mostrar(String msg, boolean ok) {
        status.setText(msg);
        status.setTextColor(ok ? Color.parseColor("#1E7E34") : Color.parseColor("#C0392B"));
    }
}
