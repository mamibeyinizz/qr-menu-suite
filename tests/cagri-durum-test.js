/**
 * Garson/hesap çağrı durumu — saf karar mantığı testi (DOM'suz).
 *
 *   node tests/cagri-durum-test.js
 */
'use strict';
const CD = require( '../modules/qr-chatbot/assets/js/cagri-durum.js' );

let hata = 0, say = 0;
function esit( beklenen, gelen, ad ) {
	say++;
	if ( JSON.stringify( beklenen ) !== JSON.stringify( gelen ) ) {
		hata++;
		console.log( 'BAŞARISIZ: ' + ad + '\n  beklenen: ' + JSON.stringify( beklenen ) + '\n  gelen:    ' + JSON.stringify( gelen ) );
	}
}

const T0 = Date.parse( '2026-12-20T12:00:00Z' );
const DK = 60000;
const yeni = ( ek ) => Object.assign( { masa: 'm1', tip: 'garson', cagriId: 'ABC123', zaman: T0, durum: 'bekliyor', onayZaman: 0 }, ek || {} );

// ── Sabitler (kullanıcı gereksinimleri)
esit( 20000, CD.YOKLAMA_MS, 'yoklama 20 sn' );
esit( 600000, CD.BEKLEME_UST_MS, 'en çok 10 dk' );
esit( 60000, CD.GELIYOR_MS, 'geliyor 60 sn' );

// ── Evre kararı: bekliyor → hatırlat (10 dk) zaman aşımı
esit( 'bekliyor', CD.faz( yeni(), T0 ), 'başlangıç: bekliyor' );
esit( 'bekliyor', CD.faz( yeni(), T0 + 10 * DK - 1 ), '10 dk\'dan 1 ms önce: bekliyor' );
esit( 'hatirlat', CD.faz( yeni(), T0 + 10 * DK ), '10 dk dolunca: tekrar hatırlat' );
esit( 'hatirlat', CD.faz( yeni(), T0 + 29 * DK ), '29 dk: hâlâ tekrar hatırlat' );
esit( 'bitti', CD.faz( yeni(), T0 + 30 * DK ), '30 dk: kayıt ömrü doldu' );
esit( 'bitti', CD.faz( null, T0 ), 'kayıt yok: bitti' );

// ── onaylandi → 60 sn "geliyor" → normal
const onayli = yeni( { durum: 'onaylandi', onayZaman: T0 + 3 * DK } );
esit( 'geliyor', CD.faz( onayli, T0 + 3 * DK ), 'onay anı: geliyor' );
esit( 'geliyor', CD.faz( onayli, T0 + 3 * DK + 59999 ), '59.9 sn: geliyor' );
esit( 'bitti', CD.faz( onayli, T0 + 4 * DK ), '60 sn sonra normale dön' );
// 10 dk'dan sonra onay gelse bile 60 sn geliyor gösterilir
esit( 'geliyor', CD.faz( yeni( { durum: 'onaylandi', onayZaman: T0 + 11 * DK } ), T0 + 11 * DK + 1000 ), 'hatırlat evresinde onay → geliyor' );

// ── Yoklama kararı: yalnız bekliyor + görünür
esit( 20000, CD.sonrakiYoklamaMs( yeni(), T0, true ), 'görünür+bekliyor: 20 sn' );
esit( -1, CD.sonrakiYoklamaMs( yeni(), T0, false ), 'sekme gizli: yoklama yok' );
esit( -1, CD.sonrakiYoklamaMs( yeni(), T0 + 10 * DK, true ), '10 dk doldu: yoklama yok' );
esit( -1, CD.sonrakiYoklamaMs( onayli, T0 + 3 * DK, true ), 'geliyor: yoklama yok' );
esit( 5000, CD.sonrakiYoklamaMs( yeni(), T0 + 10 * DK - 5000, true ), 'son 5 sn: süreyi aşmaz' );

// ── Kalan süre (geri sayım çubuğu)
esit( 600000, CD.kalanMs( yeni(), T0 ), 'bekliyor kalan = 10 dk' );
esit( 540000, CD.kalanMs( yeni(), T0 + DK ), 'bekliyor kalan azalır' );
esit( 0, CD.kalanMs( yeni(), T0 + 10 * DK ), 'hatırlat: 0' );
esit( 30000, CD.kalanMs( onayli, T0 + 3 * DK + 30000 ), 'geliyor kalan' );

// ── Durum → metin anahtarı
esit( { buton: 'garsonBekleniyorBtn', duyuru: 'garsonIletildi' }, CD.metinAnahtari( 'bekliyor', 'garson' ), 'garson bekliyor' );
esit( { buton: 'hesapBekleniyorBtn', duyuru: 'hesapIletildi' }, CD.metinAnahtari( 'bekliyor', 'hesap' ), 'hesap bekliyor' );
esit( { buton: 'garsonGeliyorBtn', duyuru: 'garsonGeliyorMsg' }, CD.metinAnahtari( 'geliyor', 'garson' ), 'garson geliyor' );
esit( { buton: 'hesapGeliyorBtn', duyuru: 'hesapGeliyorMsg' }, CD.metinAnahtari( 'geliyor', 'hesap' ), 'hesap geliyor' );
esit( 'tekrarHatirlatBtn', CD.metinAnahtari( 'hatirlat', 'hesap' ).buton, 'tekrar hatırlat (ortak)' );
esit( '', CD.metinAnahtari( 'bitti', 'garson' ).buton, 'bitti: buton metni yok (idle etiketi)' );
esit( 'garsonGeliyorBtn', CD.metinAnahtari( 'geliyor', 'bilinmeyen' ).buton, 'bilinmeyen tip garson sayılır' );
// Her anahtarın yerleşik yedeği var (qmoData.i18n yoksa boş buton kalmaz)
[ 'garson', 'hesap' ].forEach( ( t ) => [ 'bekliyor', 'geliyor', 'hatirlat' ].forEach( ( e ) => {
	const a = CD.metinAnahtari( e, t );
	esit( true, !! CD.YEDEK[ a.buton ] && !! CD.YEDEK[ a.duyuru ], 'yedek metin var: ' + e + '/' + t );
} ) );
esit( '✓ Çağrıldı · bekleniyor', CD.YEDEK.garsonBekleniyorBtn, 'garson bekleniyor metni' );
esit( '✓ İstendi · bekleniyor', CD.YEDEK.hesapBekleniyorBtn, 'hesap bekleniyor metni' );

// ── Sunucu durumunu uygula
let s = CD.durumUygula( yeni(), 'bekliyor', T0 + 20000 );
esit( [ false, 'bekliyor' ], [ s.degisti, s.kayit.durum ], 'bekliyor: değişiklik yok' );
s = CD.durumUygula( yeni(), 'onaylandi', T0 + 40000 );
esit( [ true, 'onaylandi', T0 + 40000 ], [ s.degisti, s.kayit.durum, s.kayit.onayZaman ], 'onaylandi: kayıt güncellenir' );
esit( 'bekliyor', yeni().durum, 'orijinal kayıt değişmez (kopya)' );
const s2 = CD.durumUygula( s.kayit, 'onaylandi', T0 + 99000 );
esit( [ false, T0 + 40000 ], [ s2.degisti, s2.kayit.onayZaman ], 'tekrar onaylandi: onay zamanı kaymaz (60 sn yeniden başlamaz)' );
esit( { kayit: null, degisti: true }, CD.durumUygula( yeni(), 'iptal', T0 ), 'iptal → normale dön' );
esit( { kayit: null, degisti: true }, CD.durumUygula( yeni(), 'yok', T0 ), 'yok → normale dön' );
s = CD.durumUygula( yeni(), 'anlamsiz', T0 );
esit( [ false, 'bekliyor' ], [ s.degisti, s.kayit.durum ], 'bilinmeyen değer: durum korunur' );

// ── Bekleme başlangıcı
const iso = ( ms ) => new Date( ms ).toISOString();
esit( T0 - 2 * DK, CD.beklemeBaslangici( iso( T0 - 2 * DK ), T0 ), 'sunucu zamanı geçerli: o kullanılır' );
esit( T0, CD.beklemeBaslangici( iso( T0 + 5 * DK ), T0 ), 'gelecekteki zaman (saat sapması): şimdi' );
esit( T0, CD.beklemeBaslangici( iso( T0 - 12 * DK ), T0 ), '10 dk\'dan eski (mevcut çağrı, tekrar hatırlat): saat baştan' );
esit( T0, CD.beklemeBaslangici( 'saçma', T0 ), 'geçersiz zaman: şimdi' );
esit( T0, CD.beklemeBaslangici( undefined, T0 ), 'zaman yok: şimdi' );

// ── Kayıt oluşturma (sunucu yanıtından)
esit( null, CD.kayitOlustur( { msg: 'x' }, 'garson', T0 ), 'cagriId yok (eski sunucu) → null → eski cooldown yolu' );
esit( null, CD.kayitOlustur( { cagriId: '../x' }, 'garson', T0 ), 'geçersiz kimlik → null' );
const k = CD.kayitOlustur( { cagriId: 'XYZ9', masa: 'masa-5', olusturma: iso( T0 - DK ) }, 'hesap', T0 );
esit( { masa: 'masa-5', tip: 'hesap', cagriId: 'XYZ9', zaman: T0 - DK, durum: 'bekliyor', onayZaman: 0 }, k, 'kayıt alanları' );

// ── sessionStorage'dan geri yükleme
const ham = ( o ) => JSON.stringify( o );
esit( 'ABC123', ( CD.kayitAyikla( ham( yeni() ), 'garson', 'm1', T0 + DK ) || {} ).cagriId, 'geçerli kayıt geri gelir' );
esit( null, CD.kayitAyikla( ham( yeni() ), 'hesap', 'm1', T0 + DK ), 'başka tipin kaydı reddedilir' );
esit( null, CD.kayitAyikla( ham( yeni() ), 'garson', 'm2', T0 + DK ), 'başka masa reddedilir' );
esit( 'ABC123', ( CD.kayitAyikla( ham( yeni() ), 'garson', '', T0 + DK ) || {} ).cagriId, 'masa bilinmiyorsa kabul (sunucu doğrular)' );
esit( null, CD.kayitAyikla( ham( yeni() ), 'garson', 'm1', T0 + 30 * DK ), '30 dk\'dan eski kayıt atılır' );
esit( null, CD.kayitAyikla( ham( onayli ), 'garson', 'm1', T0 + 5 * DK ), 'geliyor süresi dolmuş kayıt atılır' );
esit( 'onaylandi', ( CD.kayitAyikla( ham( onayli ), 'garson', 'm1', T0 + 3 * DK + 1000 ) || {} ).durum, 'geliyor evresindeki kayıt geri gelir' );
esit( null, CD.kayitAyikla( '{bozuk json', 'garson', 'm1', T0 ), 'bozuk JSON' );
esit( null, CD.kayitAyikla( null, 'garson', 'm1', T0 ), 'null' );
esit( null, CD.kayitAyikla( ham( yeni( { cagriId: '<script>' } ) ), 'garson', 'm1', T0 ), 'kimlik biçimi bozuksa reddedilir (depo kurcalanmış)' );
esit( null, CD.kayitAyikla( ham( yeni( { zaman: T0 + 10 * DK } ) ), 'garson', 'm1', T0 ), 'gelecekteki zaman reddedilir' );
esit( 'bekliyor', ( CD.kayitAyikla( ham( yeni( { durum: 'x' } ) ), 'garson', 'm1', T0 + DK ) || {} ).durum, 'bilinmeyen durum bekliyor sayılır' );
esit( 'hatirlat', CD.faz( CD.kayitAyikla( ham( yeni() ), 'garson', 'm1', T0 + 15 * DK ), T0 + 15 * DK ), '15 dk önceki kayıt: tekrar hatırlat evresinde açılır' );

console.log( ( hata ? 'BAŞARISIZ ' + hata : 'TAMAM' ) + ' — ' + say + ' denetim' );
process.exit( hata ? 1 : 0 );
