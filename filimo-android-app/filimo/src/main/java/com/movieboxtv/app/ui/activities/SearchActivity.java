package com.movieboxtv.app.ui.activities;

import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.appcompat.widget.Toolbar;
import androidx.recyclerview.widget.GridLayoutManager;
import androidx.recyclerview.widget.RecyclerView;
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout;

import io.github.inflationx.viewpump.ViewPumpContextWrapper;
import ir.tapsell.plus.AdRequestCallback;
import ir.tapsell.plus.AdShowListener;
import ir.tapsell.plus.TapsellPlus;
import ir.tapsell.plus.TapsellPlusBannerType;
import ir.tapsell.plus.model.TapsellPlusAdModel;
import ir.tapsell.plus.model.TapsellPlusErrorModel;
import com.movieboxtv.app.ui.Adapters.PosterAdapter;
import retrofit2.Call;
import retrofit2.Callback;
import retrofit2.Response;
import retrofit2.Retrofit;

import android.content.Context;
import android.os.Build;
import android.os.Bundle;
import android.util.Log;
import android.view.MenuItem;
import android.view.View;
import android.widget.Button;
import android.widget.ImageView;
import android.widget.LinearLayout;

import com.google.android.gms.ads.AdListener;
import com.google.android.gms.ads.AdRequest;
import com.google.android.gms.ads.AdSize;
import com.google.android.gms.ads.AdView;

import com.movieboxtv.app.Provider.PrefManager;
import com.movieboxtv.app.api.apiClient;
import com.movieboxtv.app.api.apiRest;
import com.movieboxtv.app.entity.Channel;
import com.movieboxtv.app.entity.Data;
import com.movieboxtv.app.entity.Poster;

import com.movieboxtv.app.R;

import java.util.ArrayList;

public class SearchActivity extends AppCompatActivity {

    private static final int VOICE_SEARCH = 4082;
    private static final int MENU_SEARCH = 4083;
    private static final int MENU_VOICE = 4084;
    private static final int MENU_HISTORY = 4085;
    private String query;
    private android.content.SharedPreferences searchHistory;
    private String searchHistoryKey;
    private SwipeRefreshLayout swipe_refresh_layout_list_search_search;
    private Button button_try_again;
    private LinearLayout linear_layout_layout_error;
    private RecyclerView recycler_view_activity_search;
    private ImageView image_view_empty_list;
    private GridLayoutManager gridLayoutManager;
    private PosterAdapter adapter;

    private int pastVisiblesItems, visibleItemCount, totalItemCount;
    private boolean loading = true;

    private Integer page = 0;
    private Integer position = 0;
    private Integer item = 0 ;
    ArrayList<Poster> posterArrayList = new ArrayList<>();
    ArrayList<Channel> channelArrayList = new ArrayList<>();
    private LinearLayout linear_layout_load_search_activity;

    private Integer lines_beetween_ads = 2 ;
    private boolean tabletSize;
    private Boolean native_ads_enabled = false ;
    private int type_ads = 0;
    private PrefManager prefManager;

    @Override
    protected void attachBaseContext(Context newBase) {
        super.attachBaseContext(ViewPumpContextWrapper.wrap(newBase));
    }
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_search);
        query = getIntent().getStringExtra("query");
        query = query == null ? "" : query.trim();
        searchHistory = getSharedPreferences("vod_search_history_v1", MODE_PRIVATE);
        String account = new PrefManager(this).getString("ID_USER");
        searchHistoryKey = account == null || account.trim().isEmpty() ? "guest" : "account_" + account;
        if (!query.isEmpty()) rememberQuery(query);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.JELLY_BEAN_MR1) {
            getWindow().getDecorView().setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
        }
        prefManager= new PrefManager(getApplicationContext());

        initView();
        initAction();
        if (!query.isEmpty()) loadPosters();
        else showSearchDialog();
        showAdsBanner();
    }

    private void initView() {

        tabletSize = getResources().getBoolean(R.bool.isTablet);
        if (!prefManager.getString("ADMIN_NATIVE_TYPE").equals("FALSE")){
            native_ads_enabled=true;
            if (tabletSize) {
                lines_beetween_ads=6*Integer.parseInt(prefManager.getString("ADMIN_NATIVE_LINES"));
            }else{
                lines_beetween_ads=3*Integer.parseInt(prefManager.getString("ADMIN_NATIVE_LINES"));
            }
        }
        if (checkSUBSCRIBED()) {
            native_ads_enabled=false;
        }

        Toolbar toolbar = (Toolbar)findViewById(R.id.toolbar);
        toolbar.setTitle(query);
        setSupportActionBar(toolbar);
        getSupportActionBar().setDisplayHomeAsUpEnabled(true);



        this.linear_layout_load_search_activity=findViewById(R.id.linear_layout_load_search_activity);
        this.swipe_refresh_layout_list_search_search=findViewById(R.id.swipe_refresh_layout_list_search_search);
        button_try_again            = findViewById(R.id.button_try_again);
        image_view_empty_list       = findViewById(R.id.image_view_empty_list);
        linear_layout_layout_error  = findViewById(R.id.linear_layout_layout_error);
        recycler_view_activity_search          = findViewById(R.id.recycler_view_activity_search);
        adapter = new PosterAdapter(posterArrayList,channelArrayList, this);

        recycler_view_activity_search.setHasFixedSize(true);
        recycler_view_activity_search.setAdapter(adapter);
    }



    private void loadPosters() {
        swipe_refresh_layout_list_search_search.setRefreshing(false);
        Retrofit retrofit = apiClient.getClient();
        apiRest service = retrofit.create(apiRest.class);
        Call<Data> call = service.searchData(query);
        call.enqueue(new Callback<Data>() {
            @Override
            public void onResponse(Call<Data> call, final Response<Data> response) {
                if (isFinishing() || isDestroyed()) return;
                if (response.isSuccessful() && response.body() != null){

                    if (response.body().getChannels() !=null){
                        for (int i = 0; i < response.body().getChannels().size(); i++) {
                            channelArrayList.add(response.body().getChannels().get(i));
                        }
                    }

                    if (channelArrayList.size()>0){
                        posterArrayList.add(new Poster().setTypeView(3));
                        if (native_ads_enabled){
                            Log.v("MYADS","ENABLED");
                            if (tabletSize) {
                                gridLayoutManager=  new GridLayoutManager(getApplicationContext(),6,RecyclerView.VERTICAL,false);
                                Log.v("MYADS","tabletSize");
                                gridLayoutManager.setSpanSizeLookup(new GridLayoutManager.SpanSizeLookup() {
                                    @Override
                                    public int getSpanSize(int position) {
                                        return ((position ) % (lines_beetween_ads + 1 ) == 0 || position == 0) ? 6 : 1;
                                    }
                                });
                            } else {
                                gridLayoutManager=  new GridLayoutManager(getApplicationContext(),3,RecyclerView.VERTICAL,false);
                                gridLayoutManager.setSpanSizeLookup(new GridLayoutManager.SpanSizeLookup() {
                                    @Override
                                    public int getSpanSize(int position) {
                                        return ((position ) % (lines_beetween_ads + 1 ) == 0 || position == 0) ? 3 : 1;
                                    }
                                });
                            }
                        }else {
                            if (tabletSize) {
                                gridLayoutManager=  new GridLayoutManager(getApplicationContext(),6,RecyclerView.VERTICAL,false);
                                gridLayoutManager.setSpanSizeLookup(new GridLayoutManager.SpanSizeLookup() {
                                    @Override
                                    public int getSpanSize(int position) {
                                        return ( position == 0) ? 6 : 1;
                                    }
                                });
                            } else {
                                gridLayoutManager=  new GridLayoutManager(getApplicationContext(),3,RecyclerView.VERTICAL,false);
                                gridLayoutManager.setSpanSizeLookup(new GridLayoutManager.SpanSizeLookup() {
                                    @Override
                                    public int getSpanSize(int position) {
                                        return ( position == 0) ? 3 : 1;
                                    }
                                });
                            }
                        }
                    }else{
                        if (native_ads_enabled){
                            Log.v("MYADS","ENABLED");
                            if (tabletSize) {
                                gridLayoutManager=  new GridLayoutManager(getApplicationContext(),6,RecyclerView.VERTICAL,false);
                                Log.v("MYADS","tabletSize");
                                gridLayoutManager.setSpanSizeLookup(new GridLayoutManager.SpanSizeLookup() {
                                    @Override
                                    public int getSpanSize(int position) {
                                        return ((position  + 1) % (lines_beetween_ads  + 1  ) == 0 && position!=0) ? 6 : 1;
                                    }
                                });
                            } else {
                                gridLayoutManager=  new GridLayoutManager(getApplicationContext(),3,RecyclerView.VERTICAL,false);
                                gridLayoutManager.setSpanSizeLookup(new GridLayoutManager.SpanSizeLookup() {
                                    @Override
                                    public int getSpanSize(int position) {
                                        return ((position  + 1) % (lines_beetween_ads + 1 ) == 0  && position!=0)  ? 3 : 1;
                                    }
                                });
                            }
                        }else {
                            if (tabletSize) {
                                gridLayoutManager=  new GridLayoutManager(getApplicationContext(),6,RecyclerView.VERTICAL,false);
                            } else {
                                gridLayoutManager=  new GridLayoutManager(getApplicationContext(),3,RecyclerView.VERTICAL,false);
                            }
                        }
                    }

                    if (response.body().getPosters() !=null){
                        for (int i = 0; i < response.body().getPosters().size(); i++) {
                            posterArrayList.add(response.body().getPosters().get(i).setTypeView(1));
                            if (native_ads_enabled){
                                item++;
                                if (item == lines_beetween_ads ){
                                    item= 0;
                                    if (prefManager.getString("ADMIN_NATIVE_TYPE").equals("FACEBOOK")) {
                                        posterArrayList.add(new Poster().setTypeView(4));
                                    }else if (prefManager.getString("ADMIN_NATIVE_TYPE").equals("ADMOB")){
                                        posterArrayList.add(new Poster().setTypeView(5));
                                    } else if (prefManager.getString("ADMIN_NATIVE_TYPE").equals("BOTH")){
                                        if (type_ads == 0) {
                                            posterArrayList.add(new Poster().setTypeView(4));
                                            type_ads = 1;
                                        }else if (type_ads == 1){
                                            posterArrayList.add(new Poster().setTypeView(5));
                                            type_ads = 0;
                                        }
                                    }
                                }
                            }

                        }
                    }
                    if (channelArrayList.size() == 0 && posterArrayList.size() == 0){
                            linear_layout_layout_error.setVisibility(View.GONE);
                            recycler_view_activity_search.setVisibility(View.GONE);
                            image_view_empty_list.setVisibility(View.VISIBLE);
                    }else{
                        linear_layout_layout_error.setVisibility(View.GONE);
                        recycler_view_activity_search.setVisibility(View.VISIBLE);
                        image_view_empty_list.setVisibility(View.GONE);
                    }
                }else{
                    linear_layout_layout_error.setVisibility(View.VISIBLE);
                    recycler_view_activity_search.setVisibility(View.GONE);
                    image_view_empty_list.setVisibility(View.GONE);
                }
                swipe_refresh_layout_list_search_search.setRefreshing(false);
                linear_layout_load_search_activity.setVisibility(View.GONE);
                recycler_view_activity_search.setLayoutManager(gridLayoutManager);
                adapter.notifyDataSetChanged();
            }

            @Override
            public void onFailure(Call<Data> call, Throwable t) {
                if (isFinishing() || isDestroyed()) return;
                swipe_refresh_layout_list_search_search.setRefreshing(false);
                linear_layout_layout_error.setVisibility(View.VISIBLE);
                recycler_view_activity_search.setVisibility(View.GONE);
                image_view_empty_list.setVisibility(View.GONE);
                //swipe_refresh_layout_list_search_search.setVisibility(View.GONE);
                linear_layout_load_search_activity.setVisibility(View.GONE);

            }
        });
    }

    private void initAction() {
        swipe_refresh_layout_list_search_search.setOnRefreshListener(new SwipeRefreshLayout.OnRefreshListener() {
            @Override
            public void onRefresh() {
                item = 0;
                page = 0;
                loading = true;
                posterArrayList.clear();
                channelArrayList.clear();
                adapter.notifyDataSetChanged();
                loadPosters();
            }
        });
        button_try_again.setOnClickListener(new View.OnClickListener() {
            @Override
            public void onClick(View view) {
                item = 0;
                page = 0;
                loading = true;
                posterArrayList.clear();
                channelArrayList.clear();
                adapter.notifyDataSetChanged();
                loadPosters();
            }
        });
    }

    private java.util.ArrayList<String> recentSearches() {
        java.util.ArrayList<String> items = new java.util.ArrayList<>();
        try {
            org.json.JSONArray array = new org.json.JSONArray(searchHistory.getString(searchHistoryKey, "[]"));
            for (int i = 0; i < array.length(); i++) {
                String value = array.optString(i, "").trim();
                if (!value.isEmpty()) items.add(value);
            }
        } catch (org.json.JSONException ignored) { }
        return items;
    }

    private void rememberQuery(String term) {
        java.util.ArrayList<String> items = recentSearches();
        for (int i = items.size() - 1; i >= 0; i--) {
            if (items.get(i).equalsIgnoreCase(term)) items.remove(i);
        }
        items.add(0, term);
        org.json.JSONArray result = new org.json.JSONArray();
        for (int i = 0; i < Math.min(20, items.size()); i++) result.put(items.get(i));
        searchHistory.edit().putString(searchHistoryKey, result.toString()).apply();
    }

    private void submitSearch(String term) {
        term = term == null ? "" : term.trim();
        if (term.isEmpty()) return;
        android.content.Intent intent = new android.content.Intent(this, SearchActivity.class);
        intent.putExtra("query", term);
        startActivity(intent);
        finish();
    }

    private void showSearchDialog() {
        android.widget.EditText field = new android.widget.EditText(this);
        field.setSingleLine(true);
        field.setHint("نام فیلم، سریال یا بازیگر");
        field.setText(query);
        field.setSelectAllOnFocus(true);
        field.setTextDirection(View.TEXT_DIRECTION_RTL);
        field.setFilters(new android.text.InputFilter[]{new android.text.InputFilter.LengthFilter(150)});
        new androidx.appcompat.app.AlertDialog.Builder(this)
                .setTitle("جستجوی محتوا")
                .setView(field)
                .setPositiveButton("جستجو", (dialog, which) -> submitSearch(field.getText().toString()))
                .setNeutralButton("تاریخچه", (dialog, which) -> showSearchHistory())
                .setNegativeButton("بستن", null).show();
    }

    private void showSearchHistory() {
        java.util.ArrayList<String> recent = recentSearches();
        androidx.appcompat.app.AlertDialog.Builder dialog = new androidx.appcompat.app.AlertDialog.Builder(this)
                .setTitle("جستجوهای اخیر").setNegativeButton("بستن", null);
        if (recent.isEmpty()) dialog.setMessage("هنوز جستجویی ثبت نشده است.");
        else dialog.setItems(recent.toArray(new String[0]), (d, index) -> submitSearch(recent.get(index)))
                .setNeutralButton("پاک کردن تاریخچه", (d, which) -> searchHistory.edit().remove(searchHistoryKey).apply());
        dialog.show();
    }

    private void startVoiceSearch() {
        android.content.Intent intent = new android.content.Intent(android.speech.RecognizerIntent.ACTION_RECOGNIZE_SPEECH);
        intent.putExtra(android.speech.RecognizerIntent.EXTRA_LANGUAGE_MODEL, android.speech.RecognizerIntent.LANGUAGE_MODEL_FREE_FORM);
        intent.putExtra(android.speech.RecognizerIntent.EXTRA_LANGUAGE, "fa-IR");
        intent.putExtra(android.speech.RecognizerIntent.EXTRA_PROMPT, "نام فیلم یا سریال را بگویید");
        try {
            startActivityForResult(intent, VOICE_SEARCH);
        } catch (android.content.ActivityNotFoundException e) {
            android.widget.Toast.makeText(this, "جستجوی صوتی در این دستگاه در دسترس نیست", android.widget.Toast.LENGTH_SHORT).show();
        }
    }

    @Override
    public boolean onCreateOptionsMenu(android.view.Menu menu) {
        menu.add(0, MENU_SEARCH, 0, "جستجو").setShowAsAction(android.view.MenuItem.SHOW_AS_ACTION_IF_ROOM);
        menu.add(0, MENU_VOICE, 1, "جستجوی صوتی").setShowAsAction(android.view.MenuItem.SHOW_AS_ACTION_NEVER);
        menu.add(0, MENU_HISTORY, 2, "تاریخچه جستجو").setShowAsAction(android.view.MenuItem.SHOW_AS_ACTION_NEVER);
        return true;
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, android.content.Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode != VOICE_SEARCH || resultCode != RESULT_OK || data == null) return;
        java.util.ArrayList<String> results = data.getStringArrayListExtra(android.speech.RecognizerIntent.EXTRA_RESULTS);
        if (results != null && !results.isEmpty()) submitSearch(results.get(0));
    }

    @Override
    public boolean onOptionsItemSelected(MenuItem itemMenu) {
        if (itemMenu.getItemId() == MENU_SEARCH) { showSearchDialog(); return true; }
        if (itemMenu.getItemId() == MENU_VOICE) { startVoiceSearch(); return true; }
        if (itemMenu.getItemId() == MENU_HISTORY) { showSearchHistory(); return true; }
        switch (itemMenu.getItemId()) {
            // Respond to the action bar's Up/Home button
            case android.R.id.home:
                super.onBackPressed();
                return true;
        }
        return super.onOptionsItemSelected(itemMenu);
    }

    public boolean checkSUBSCRIBED(){
        PrefManager prefManager= new PrefManager(getApplicationContext());
        if (!prefManager.getString("SUBSCRIBED").equals("TRUE")) {
            return false;
        }
        return true;
    }
    public void showAdsBanner() {
        if (getString(R.string.AD_MOB_ENABLED_BANNER).equals("true")) {
            if (!checkSUBSCRIBED()) {
                PrefManager prefManager= new PrefManager(getApplicationContext());
                if (prefManager.getString("ADMIN_BANNER_TYPE").equals("FACEBOOK")){
                    showFbBanner();
                }
                if (prefManager.getString("ADMIN_BANNER_TYPE").equals("ADMOB")){
                    showAdmobBanner();
                }
                if (prefManager.getString("ADMIN_BANNER_TYPE").equals("BOTH")) {
                    if (prefManager.getString("Banner_Ads_display").equals("FACEBOOK")) {
                        prefManager.setString("Banner_Ads_display", "ADMOB");
                        showAdmobBanner();
                    } else {
                        prefManager.setString("Banner_Ads_display", "FACEBOOK");
                        showFbBanner();
                    }
                }
            }
        }
    }
    public void showAdmobBanner(){
        PrefManager prefManager= new PrefManager(getApplicationContext());
        LinearLayout linear_layout_ads =  (LinearLayout) findViewById(R.id.linear_layout_ads);
        final AdView mAdView = new AdView(this);
        mAdView.setAdSize(AdSize.SMART_BANNER);
        mAdView.setAdUnitId(prefManager.getString("ADMIN_BANNER_ADMOB_ID"));
        AdRequest adRequest = new AdRequest.Builder()
                .build();
        mAdView.loadAd(adRequest);
        linear_layout_ads.addView(mAdView);

        mAdView.setAdListener(new AdListener() {
            @Override
            public void onAdLoaded() {
                super.onAdLoaded();
                mAdView.setVisibility(View.VISIBLE);
            }
        });
    }
    String standardBannerResponseId;
    public void showFbBanner(){
        PrefManager prefManager= new PrefManager(getApplicationContext());
        TapsellPlus.requestStandardBannerAd(
                this, prefManager.getString("ADMIN_BANNER_FACEBOOK_ID"),
                TapsellPlusBannerType.BANNER_320x50,
                new AdRequestCallback() {
                    @Override
                    public void response(TapsellPlusAdModel tapsellPlusAdModel) {
                        super.response(tapsellPlusAdModel);
                        //Ad is ready to show
                        //Put the ad's responseId to your responseId variable
                        standardBannerResponseId = tapsellPlusAdModel.getResponseId();
                        tapsellbanner();
                    }

                    @Override
                    public void error(@NonNull String message) {
                    }
                });
    }

    public void tapsellbanner(){

        TapsellPlus.showStandardBannerAd(this, standardBannerResponseId,
                findViewById(R.id.linear_layout_ads),
                new AdShowListener() {
                    @Override
                    public void onOpened(TapsellPlusAdModel tapsellPlusAdModel) {
                        super.onOpened(tapsellPlusAdModel);
                    }

                    @Override
                    public void onError(TapsellPlusErrorModel tapsellPlusErrorModel) {
                        super.onError(tapsellPlusErrorModel);
                    }
                });
    }
}
