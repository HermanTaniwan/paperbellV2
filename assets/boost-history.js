window.PaperbellBoostHistory = {
 props:{api:{type:Function,required:true}},
 data(){return{items:[],loading:false,error:'',search:'',page:1,pageSize:20}},
 mounted(){this.load()},
 watch:{search(){this.page=1}},
 computed:{
  filtered(){const q=this.search.trim().toLocaleLowerCase('id-ID');return this.items.filter(item=>`${item.name} ${item.sku} ${item.item_id}`.toLocaleLowerCase('id-ID').includes(q))},
  pages(){return Math.max(1,Math.ceil(this.filtered.length/this.pageSize))},
  rows(){return this.filtered.slice((this.page-1)*this.pageSize,this.page*this.pageSize)},
 },
 methods:{
  async load(){if(this.loading)return;this.loading=true;this.error='';try{const data=await this.api('shopee_boost_history');this.items=data.items;this.page=1}catch(e){this.error=e.message||'Gagal memuat riwayat boost.'}finally{this.loading=false}},
  time(at){return new Intl.DateTimeFormat('id-ID',{dateStyle:'medium',timeStyle:'short',timeZone:'Asia/Jakarta'}).format(new Date(at))+' WIB'},
 },
 template:`<article class="panel shopee-card boost-history-card" :aria-busy="loading">
  <div class="shopee-card-head"><div><h4>Riwayat boost produk Shopee</h4><p>Hanya boost yang berhasil. Riwayat lebih dari 1 bulan otomatis dihapus.</p></div><button type="button" class="ghost" :disabled="loading" @click="load">{{loading?'Memuat...':'Muat ulang'}}</button></div>
  <p v-if="error" class="product-clicks-error" role="alert">{{error}}</p>
  <label>Cari produk / SKU / ID Shopee <input v-model="search" type="search" placeholder="Nama produk, SKU, atau ID Shopee"></label>
  <p>{{filtered.length}} boost berhasil dalam 1 bulan terakhir</p>
  <div class="shopee-table-wrap"><table class="shopee-product-table"><thead><tr><th>Waktu boost (WIB)</th><th>Produk</th><th>SKU</th><th>ID Shopee</th></tr></thead><tbody>
   <tr v-for="(item,index) in rows" :key="item.at+'-'+item.item_id+'-'+index"><td>{{time(item.at)}}</td><td><b>{{item.name||'Produk tanpa nama'}}</b></td><td>{{item.sku||'—'}}</td><td>{{item.item_id}}</td></tr>
   <tr v-if="!rows.length"><td colspan="4">{{loading?'Memuat riwayat...':error?'Riwayat belum dapat dimuat.':search?'Tidak ada produk yang cocok.':'Belum ada boost berhasil dalam 1 bulan terakhir.'}}</td></tr>
  </tbody></table></div>
  <div v-if="pages>1" class="shopee-card-head"><button class="ghost" type="button" :disabled="page<=1" @click="page--">Sebelumnya</button><span>Halaman {{page}} / {{pages}}</span><button class="ghost" type="button" :disabled="page>=pages" @click="page++">Berikutnya</button></div>
 </article>`,
};
