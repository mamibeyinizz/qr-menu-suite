/**
 * Servis Paneli sayaç/akış mantığı testi (DOM'suz saf fonksiyonlar).
 *
 *   node tests/servis-paneli-sayac-test.js
 */
'use strict';
const G = require( '../modules/qr-servis-paneli/assets/js/panel-mantik.js' );

let hata = 0, say = 0;
function esit( beklenen, gelen, ad ) {
	say++;
	if ( JSON.stringify( beklenen ) !== JSON.stringify( gelen ) ) {
		hata++;
		console.log( 'BAŞARISIZ: ' + ad + '\n  beklenen: ' + JSON.stringify( beklenen ) + '\n  gelen:    ' + JSON.stringify( gelen ) );
	}
}

const T0 = 1788000000;

// Açık kart: sayaç ilerler.
const acik = { durum: 'bekliyor', tip: 'garson', olusmaTs: T0 };
esit( 0, G.gecenSaniye( acik, T0 ), 'açık: 0 sn' );
esit( 95, G.gecenSaniye( acik, T0 + 95 ), 'açık: ilerler' );
esit( 0, G.gecenSaniye( acik, T0 - 5 ), 'açık: saat kayması negatif olmaz' );
esit( 0, G.gecenSaniye( { durum: 'bekliyor', olusmaTs: 0 }, T0 ), 'oluşma yoksa 0' );
esit( '1:35', G.sureMetni( 95 ), 'sayaç biçimi' );
esit( '0:05', G.sureMetni( 5 ), 'sayaç biçimi 0:05' );

// Kapalı kart: sayaç DURUR, süre = bitiş - oluşma.
const kapali = { durum: 'tamamlandi', tip: 'garson', olusmaTs: T0, bitisTs: T0 + 130 };
esit( 130, G.gecenSaniye( kapali, T0 + 130 ), 'kapalı: bitişte' );
esit( 130, G.gecenSaniye( kapali, T0 + 99999 ), 'kapalı: zaman geçse de sabit' );
esit( '2 dk 10 sn', G.sureYazi( 130 ), 'süre yazısı 2 dk 10 sn' );
esit( '45 sn', G.sureYazi( 45 ), 'süre yazısı 45 sn' );
esit( '1 dk 0 sn', G.sureYazi( 60 ), 'süre yazısı 1 dk 0 sn' );
esit( 40, G.gecenSaniye( { durum: 'iptal', olusmaTs: T0, bitisTs: T0 + 40 }, T0 + 5000 ), 'iptal: sabit' );
esit( null, G.gecenSaniye( { durum: 'tamamlandi', olusmaTs: T0, bitisTs: 0 }, T0 + 5000 ), 'kapalı, bitiş bilinmiyor: null (sayaç yok)' );
esit( 0, G.gecenSaniye( { durum: 'tamamlandi', olusmaTs: T0, bitisTs: T0 - 3 }, T0 ), 'bitiş < oluşma: 0' );

// Aciliyet yalnızca açıkta.
esit( 'yesil', G.aciliyet( 10, 'bekliyor', 180, 420 ), 'yeşil' );
esit( 'sari', G.aciliyet( 180, 'hazirlaniyor', 180, 420 ), 'sarı' );
esit( 'kirmizi', G.aciliyet( 900, 'serviste', 180, 420 ), 'kırmızı' );
esit( '', G.aciliyet( 900, 'tamamlandi', 180, 420 ), 'tamamlandı: aciliyet yok' );
esit( '', G.aciliyet( 900, 'iptal', 180, 420 ), 'iptal: aciliyet yok' );
esit( '', G.aciliyet( null, 'tamamlandi', 180, 420 ), 'null süre: aciliyet yok' );

// Tip filtresi → gizli sütunlar.
esit( [ 'hazirlaniyor', 'serviste' ], G.gizliSutunlar( 'garson' ), 'garson: gizli' );
esit( [ 'hazirlaniyor', 'serviste' ], G.gizliSutunlar( 'hesap' ), 'hesap: gizli' );
esit( [], G.gizliSutunlar( 'siparis' ), 'sipariş: hepsi görünür' );
esit( [], G.gizliSutunlar( '' ), 'hepsi: hepsi görünür' );

// Düğmeler kart tipine göre.
const akisTip = {
	siparis: { bekliyor: [ 'hazirlaniyor', 'iptal' ], hazirlaniyor: [ 'serviste', 'bekliyor', 'iptal' ] },
	garson: { bekliyor: [ 'tamamlandi', 'iptal' ], tamamlandi: [], iptal: [] },
	hesap: { bekliyor: [ 'tamamlandi', 'iptal' ], tamamlandi: [], iptal: [] }
};
esit( [ 'tamamlandi', 'iptal' ], G.hedefler( akisTip, 'garson', 'bekliyor' ), 'garson düğmeleri' );
esit( [ 'tamamlandi', 'iptal' ], G.hedefler( akisTip, 'hesap', 'bekliyor' ), 'hesap düğmeleri' );
esit( [ 'hazirlaniyor', 'iptal' ], G.hedefler( akisTip, 'siparis', 'bekliyor' ), 'sipariş düğmeleri' );
esit( [], G.hedefler( akisTip, 'garson', 'tamamlandi' ), 'terminal: düğme yok' );
esit( [], G.hedefler( akisTip, 'uydurma', 'bekliyor' ), 'bilinmeyen tip: düğme yok' );

// Kapalı sütun: son 20 + tümü.
const cok = [];
for ( let i = 0; i < 25; i++ ) {
	cok.push( { id: 'k' + i, durum: 'tamamlandi', olusmaTs: T0, bitisTs: T0 + i } );
}
const son = G.sutunKartlari( cok, 'tamamlandi', 20, false );
esit( 20, son.kartlar.length, 'kapalı: 20 kart' );
esit( 'k24', son.kartlar[ 0 ].id, 'kapalı: en yeni üstte' );
esit( [ 25, true ], [ son.toplam, son.kesik ], 'kapalı: toplam ve kesik' );
esit( 25, G.sutunKartlari( cok, 'tamamlandi', 20, true ).kartlar.length, 'tümünü göster' );
esit( 5, G.sutunKartlari( cok.slice( 0, 5 ), 'iptal', 20, false ).kartlar.length, '20 altı kesilmez' );
esit( 25, G.sutunKartlari( cok, 'bekliyor', 20, false ).kartlar.length, 'açık sütun kesilmez' );

console.log( ( say - hata ) + '/' + say + ' geçti' );
process.exit( hata ? 1 : 0 );
