package pe.leidy.trabajador;

import android.app.*;
import android.os.Bundle;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.text.InputType;
import android.view.*;
import android.widget.*;
import org.json.*;
import java.io.*;
import java.net.*;
import java.nio.charset.StandardCharsets;
import java.util.*;
import java.util.concurrent.*;

/** Native Android client. Credentials and bearer token are held only in memory. */
public class MainActivity extends Activity {
    final int ink=Color.rgb(24,43,48), teal=Color.rgb(0,108,97), muted=Color.rgb(95,113,115);
    LinearLayout page, body; TextView status; String base="", token="", name="";
    final ExecutorService worker=Executors.newSingleThreadExecutor();
    int screen=0; boolean busy=false; long generation=0;
    interface Result { void accept(JSONObject json) throws Exception; }

    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(ink); getWindow().setNavigationBarColor(Color.WHITE);
        base=getPreferences(0).getString("server", ""); login();
    }
    int dp(int n) { return (int)(n*getResources().getDisplayMetrics().density); }
    TextView text(String value,int size,int color) {
        TextView v=new TextView(this); v.setText(value); v.setTextSize(size); v.setTextColor(color);
        v.setPadding(0,dp(6),0,dp(6)); return v;
    }
    void title(LinearLayout parent,String value,int size) {
        TextView v=text(value,size,ink); v.setTypeface(null,Typeface.BOLD); parent.addView(v);
    }
    GradientDrawable rounded(int color) { GradientDrawable d=new GradientDrawable(); d.setColor(color); d.setCornerRadius(dp(16)); return d; }
    LinearLayout column() { LinearLayout l=new LinearLayout(this); l.setOrientation(1); return l; }
    void shell(String heading,String subtitle) {
        generation++; screen=0;
        page=column(); page.setPadding(dp(22),dp(22),dp(22),dp(18)); page.setBackgroundColor(Color.rgb(243,247,246));
        page.setOnApplyWindowInsetsListener((v,insets)->{ v.setPadding(dp(22),dp(18)+insets.getSystemWindowInsetTop(),dp(22),dp(18)+insets.getSystemWindowInsetBottom()); return insets; });
        TextView brand=text("LEIDY  /  EQUIPO",12,teal); brand.setTypeface(null,Typeface.BOLD); page.addView(brand);
        title(page,heading,28); page.addView(text(subtitle,14,muted));
        status=text("",14,teal); status.setAccessibilityLiveRegion(View.ACCESSIBILITY_LIVE_REGION_POLITE); page.addView(status);
        ScrollView scroll=new ScrollView(this); body=column(); scroll.addView(body);
        page.addView(scroll,new LinearLayout.LayoutParams(-1,0,1)); setContentView(page);
    }
    EditText field(LinearLayout parent,String label,int input,String value) {
        parent.addView(text(label,13,muted)); EditText e=new EditText(this); e.setTextSize(16); e.setSingleLine(true);
        e.setInputType(input); e.setText(value); e.setPadding(dp(12),dp(8),dp(12),dp(8)); e.setBackground(rounded(Color.WHITE));
        parent.addView(e,new LinearLayout.LayoutParams(-1,dp(50))); return e;
    }
    Button button(LinearLayout parent,String label,Runnable action) {
        Button b=new Button(this); b.setText(label); b.setTextSize(14); b.setAllCaps(false); b.setTextColor(Color.WHITE); b.setBackground(rounded(teal));
        LinearLayout.LayoutParams p=new LinearLayout.LayoutParams(-1,dp(50)); p.topMargin=dp(12); parent.addView(b,p);
        b.setOnClickListener(v->{ if(!busy) action.run(); }); return b;
    }
    LinearLayout card(String heading,String detail) {
        LinearLayout c=column(); c.setPadding(dp(16),dp(12),dp(16),dp(14)); c.setBackground(rounded(Color.WHITE));
        LinearLayout.LayoutParams p=new LinearLayout.LayoutParams(-1,-2); p.bottomMargin=dp(12); body.addView(c,p);
        title(c,heading,18); c.addView(text(detail,14,muted)); return c;
    }
    void backButton() { button(body,"Volver al inicio",this::home); }
    JSONObject obj(String... pairs) {
        JSONObject j=new JSONObject(); try {for(int i=0;i<pairs.length;i+=2) j.put(pairs[i],pairs[i+1]);} catch(JSONException e){throw new IllegalStateException(e);} return j;
    }
    void login() {
        shell("Tu jornada, conectada", "Accede con tu cuenta de trabajador."); screen=1;
        EditText server=field(body,"Dirección del sistema",InputType.TYPE_CLASS_TEXT|InputType.TYPE_TEXT_VARIATION_URI,base);
        server.setHint("https://sistema.empresa.pe");
        EditText id=field(body,"DNI o correo",InputType.TYPE_CLASS_TEXT,"");
        EditText pass=field(body,"Contraseña",InputType.TYPE_CLASS_TEXT|InputType.TYPE_TEXT_VARIATION_PASSWORD,"");
        button(body,"Ingresar",()->{
            String candidate=server.getText().toString().trim().replaceAll("/+$", "");
            try {
                URI u=new URI(candidate);
                boolean local="http".equals(u.getScheme()) && isLocal(u.getHost());
                if((!"https".equals(u.getScheme())&&!local)||u.getHost()==null||u.getUserInfo()!=null||u.getQuery()!=null||u.getFragment()!=null||!(u.getPath().isEmpty()||u.getPath().equals("/"))) throw new Exception();
            } catch(Exception e) {status.setText("Usa HTTPS, o HTTP con una IP privada para la demostración local.");return;}
            base=candidate;
            api("POST","login",obj("email",id.getText().toString().trim(),"password",pass.getText().toString(),"device_name","Android trabajador"),j->{
                token=j.getString("token"); name=j.getJSONObject("user").getString("name"); pass.setText("");
                getPreferences(0).edit().putString("server",base).apply(); home();
            });
        });
        body.addView(text("La dirección debe corresponder al mismo servidor de la web. Para una demo local, conecta el celular y la computadora a la misma red.",13,muted));
    }
    boolean isLocal(String host) {
        if(host==null)return false;
        if(host.equals("localhost")||host.equals("10.0.2.2"))return true;
        try { if(!host.matches("[0-9.]+"))return false; InetAddress a=InetAddress.getByName(host); return a.isSiteLocalAddress()||a.isLoopbackAddress(); }catch(Exception e){return false;}
    }
    void home() {
        shell("Hola, "+name,"Espacio del trabajador · Datos compartidos con la web"); screen=2;
        card("Atención comercial","Consulta disponibilidad, registra clientes y separa lotes.");
        button(body,"Consultar lotes",()->lots(1)); button(body,"Clientes",()->clients(1)); button(body,"Mis reservas",()->reservations(1));
        button(body,"Cerrar sesión",()->api("POST","logout",obj(),j->{token="";login();}));
        body.addView(text("La administración, las ventas y los cobros se gestionan desde la web.",13,muted));
    }
    void lots(int pageNumber) {
        shell("Lotes", "Disponibilidad del sistema · Página "+pageNumber); backButton();
        api("GET","lots?page="+pageNumber,null,j->{
            JSONArray data=j.getJSONArray("data"); if(data.length()==0)body.addView(text("No hay lotes para mostrar.",16,muted));
            for(int i=0;i<data.length();i++) {
                JSONObject lot=data.getJSONObject(i);
                LinearLayout c=card(lot.optString("proyecto")+" · "+lot.optString("manzana")+"-"+lot.optString("numero"),lot.optString("estado")+"  ·  "+lot.optString("area_m2")+" m²\n"+lot.optString("moneda")+" "+lot.optString("precio_total"));
                if("DISPONIBLE".equals(lot.optString("estado"))) button(c,"Reservar este lote",()->reservationForm(lot));
            } pagination(j,()->lots(pageNumber+1),()->lots(pageNumber-1),pageNumber);
        });
    }
    void clients(int p) {
        shell("Clientes","Consulta y registro · Página "+p); backButton(); button(body,"Registrar cliente",this::clientForm);
        api("GET","clients?page="+p,null,j->{
            JSONArray a=j.getJSONArray("data"); if(a.length()==0)body.addView(text("Aún no hay clientes registrados.",16,muted));
            for(int i=0;i<a.length();i++) { JSONObject c=a.getJSONObject(i);card(c.optString("nombres")+" "+c.optString("apellidos"),"DNI "+c.optString("dni")+"\n"+c.optString("telefono", "")); }
            pagination(j,()->clients(p+1),()->clients(p-1),p);
        });
    }
    void clientForm() {
        shell("Nuevo cliente","Registra datos ficticios para la demostración."); backButton();
        EditText dni=field(body,"DNI (8 dígitos)",InputType.TYPE_CLASS_NUMBER,"");
        EditText first=field(body,"Nombres",InputType.TYPE_CLASS_TEXT|InputType.TYPE_TEXT_FLAG_CAP_WORDS,"");
        EditText last=field(body,"Apellidos",InputType.TYPE_CLASS_TEXT|InputType.TYPE_TEXT_FLAG_CAP_WORDS,"");
        EditText phone=field(body,"Teléfono (opcional)",InputType.TYPE_CLASS_PHONE,"");
        button(body,"Guardar cliente",()->api("POST","clients",obj("dni",dni.getText().toString().trim(),"nombres",first.getText().toString().trim(),"apellidos",last.getText().toString().trim(),"telefono",phone.getText().toString().trim()),j->{clients(1);status.setText("Cliente registrado. Ya está disponible en la web.");}));
    }
    void reservationForm(JSONObject lot) {
        shell("Nueva reserva",lot.optString("proyecto")+" · Lote "+lot.optString("manzana")+"-"+lot.optString("numero")); backButton();
        body.addView(text("Primero registra al cliente si todavía no existe.",14,muted));
        EditText dni=field(body,"DNI del cliente registrado",InputType.TYPE_CLASS_NUMBER,"");
        Calendar next=Calendar.getInstance(TimeZone.getTimeZone("America/Lima")); next.add(Calendar.DAY_OF_MONTH,1);
        String date=String.format(Locale.ROOT,"%04d-%02d-%02d",next.get(Calendar.YEAR),next.get(Calendar.MONTH)+1,next.get(Calendar.DAY_OF_MONTH));
        EditText due=field(body,"Vencimiento (AAAA-MM-DD)",InputType.TYPE_CLASS_DATETIME,date);
        EditText price=field(body,"Precio acordado ("+lot.optString("moneda")+")",InputType.TYPE_CLASS_NUMBER|InputType.TYPE_NUMBER_FLAG_DECIMAL,lot.optString("precio_total"));
        EditText terms=field(body,"Condiciones (opcional)",InputType.TYPE_CLASS_TEXT,"");
        String requestToken=UUID.randomUUID().toString();
        button(body,"Confirmar reserva",()->{
            JSONObject payload=obj("token",requestToken,"land_lot_id",lot.optString("id"),"client_dni",dni.getText().toString().trim(),"fecha_vencimiento",due.getText().toString().trim(),"precio_acordado",price.getText().toString().trim().replace(',','.'),"condiciones",terms.getText().toString().trim());
            new AlertDialog.Builder(this).setTitle("Confirmar reserva").setMessage("Se reservará este lote en el sistema compartido con la web. ¿Continuar?")
                .setNegativeButton("Volver",null).setPositiveButton("Reservar",(dialog,which)->api("POST","reservations",payload,j->{reservations(1);status.setText("Reserva registrada. Ya puede revisarse desde la web.");})).show();
        });
    }
    void reservations(int p) {
        shell("Mis reservas","Operaciones registradas por tu cuenta · Página "+p); backButton();
        api("GET","reservations?page="+p,null,j->{
            JSONArray a=j.getJSONArray("data");if(a.length()==0)body.addView(text("Todavía no has registrado reservas.",16,muted));
            for(int i=0;i<a.length();i++){JSONObject r=a.getJSONObject(i);card(r.optString("codigo")+" · "+r.optString("estado"),r.optString("cliente")+"\n"+r.optString("lote")+"\n"+r.optString("moneda")+" "+r.optString("precio_acordado")+"\nVence: "+r.optString("fecha_vencimiento"));}
            pagination(j,()->reservations(p+1),()->reservations(p-1),p);
        });
    }
    void pagination(JSONObject j,Runnable next,Runnable previous,int current) {
        if(current>1)button(body,"Página anterior",previous);
        if(current<j.optInt("last_page",1))button(body,"Página siguiente",next);
    }
    void api(String method,String path,JSONObject payload,Result callback) {
        if(busy)return; busy=true; long requestedGeneration=generation; status.setText("Conectando… El primer acceso al hosting gratuito puede tardar un minuto.");
        final String requestBase=base,requestToken=token;
        worker.execute(()->{
            JSONObject answer=null;String error=null; int code=0; HttpURLConnection c=null;
            try {
                c=(HttpURLConnection)new URL(requestBase+"/api/mobile/"+path).openConnection();
                c.setInstanceFollowRedirects(false); c.setConnectTimeout(90000);c.setReadTimeout(90000);c.setRequestMethod(method);
                c.setRequestProperty("Accept","application/json"); c.setRequestProperty("Content-Type","application/json");
                if(!requestToken.isEmpty())c.setRequestProperty("Authorization","Bearer "+requestToken);
                if(payload!=null) {c.setDoOutput(true); try(OutputStream out=c.getOutputStream()){out.write(payload.toString().getBytes(StandardCharsets.UTF_8));}}
                code=c.getResponseCode(); InputStream input=code>=200&&code<300?c.getInputStream():c.getErrorStream();
                if(input==null)throw new IOException("Respuesta vacía");
                ByteArrayOutputStream bytes=new ByteArrayOutputStream();try(InputStream in=input){byte[] b=new byte[4096];int n;while((n=in.read(b))!=-1){bytes.write(b,0,n);if(bytes.size()>2_000_000)throw new IOException("Respuesta demasiado grande");}}
                try {answer=new JSONObject(new String(bytes.toByteArray(),StandardCharsets.UTF_8));} catch(JSONException e){throw new IOException("La dirección no devuelve la API móvil. Revisa la instalación del servidor.");}
                if(code<200||code>=300){
                    JSONObject errors=answer.optJSONObject("errors");
                    if(errors!=null && errors.keys().hasNext()){Object first=errors.get(errors.keys().next());error=first instanceof JSONArray?((JSONArray)first).optString(0):first.toString();}
                    else error=answer.optString("message","No se pudo completar la operación.");
                }
            }catch(Exception e){error=e instanceof IOException&&e.getMessage()!=null&&e.getMessage().startsWith("La dirección")?e.getMessage():"No se pudo conectar. Revisa la dirección, la red y que el servidor esté encendido. Si estabas guardando una reserva, puedes reintentar sin duplicarla.";}
            finally{if(c!=null)c.disconnect();}
            final JSONObject response=answer; final String message=error; final int httpCode=code;
            runOnUiThread(()->{
                busy=false;if(isFinishing()||isDestroyed()||generation!=requestedGeneration)return;
                if(httpCode==401&&!requestToken.isEmpty()){token="";login();status.setText("Tu sesión terminó. Vuelve a ingresar.");return;}
                if(message!=null){status.setText(message);return;}
                status.setText("");try{callback.accept(response);}catch(Exception e){status.setText("La respuesta del servidor no es compatible con esta versión de la app.");}
            });
        });
    }
    @Override public void onBackPressed() {
        if(busy){status.setText("Espera a que termine la operación.");return;}
        if(screen==1||screen==2)super.onBackPressed();else home();
    }
    @Override public void onDestroy(){super.onDestroy();worker.shutdownNow();}
}
