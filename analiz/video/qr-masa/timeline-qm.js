// QR Masa Reels — sahne süreleri tek yerde (toplam 25,0 sn). Tarayıcı + Node.
(function (g) {
  const TL = {
    W: 1080, H: 1920, FPS: 30, DUR: 25,
    UCRET_CUMLESI: true, // kullanıcının yayınlanmış gönderilerine dayanıyor; kodda kanıtı yok
    scenes: [
      { id: 1, ad: 'kanca', t0: 0, t1: 2.5 },
      { id: 2, ad: 'problem', t0: 2.5, t1: 7.5 },
      { id: 3, ad: 'cozum', t0: 7.5, t1: 12 },
      { id: 4, ad: 'takip', t0: 12, t1: 19 },
      { id: 5, ad: 'rapor', t0: 19, t1: 22.5 },
      { id: 6, ad: 'kapanis', t0: 22.5, t1: 25 },
    ],
    curtainDur: 0.3, curtains: [{ at: 7.5, to: 1 }, { at: 22.5, to: 0 }],
    loopFade: 0.3,
    // B bölgesi pencereleri
    krokiWin: [[2.34, 7.8, 0.16], [10.8, 19.3, 0.26], [22.2, 25.6, 0.26]],
    panelWin: [[7.5, 9.95, 0.3, 0.12], [18.9, 22.5, 0.3, 0.3]],
    gridWin: [9.8, 11.2], gridFill: [9.8, 11.0],
    uniqueFrom: 10.0,
    // C plakası
    C: [
      { a: 2.7, b: 5.0, lines: ['Tüm masalarda aynı QR kodu mu var?'] },
      { a: 5.0, b: 7.34, lines: ['Hangi masanın ne istediğini nasıl bileceksiniz?'] },
      { a: 8.0, b: 11.84, lines: ['Masa sayınız kadar QR kod.', 'QR başına ücret yok.'], ucret: true },
      { a: 12.2, b: 18.84, lines: ['Hangi masadan geldiği, her zaman belli.'] },
      { a: 19.2, b: 22.34, lines: ['Hiç okutulmayan masalar da görünür.'] },
      { a: 22.8, b: 24.84, lines: ['Restoranınızı masa masa yönetin.'] },
    ],
    tableNums: [1, 3, 5, 7, 9, 11],
    qmarks: { tables: [1, 4, 5], a: 3.2, b: 7.3 },
    icons: [{ k: 'zil', a: 4.2, b: 5.2, x: 230 }, { k: 'canta', a: 4.7, b: 5.9, x: 540 }, { k: 'fis', a: 5.2, b: 6.5, x: 850 }],
    bubbles: [
      { a: 12.3, b: 14.4, side: 'L', masa: 7, icon: 'fis', text: 'Masa 7 hesap istiyor.' },
      { a: 14.5, b: 16.6, side: 'R', masa: 3, icon: 'canta', text: 'Masa 3 sipariş gönderdi: sandviç.' },
      { a: 16.7, b: 18.8, side: 'L', masa: 11, icon: 'zil', text: 'Masa 11 garson çağırıyor.' },
    ],
    hookOut: [2.34, 2.5],
  };
  if (typeof module !== 'undefined') module.exports = TL; else g.TL = TL;
})(typeof window !== 'undefined' ? window : globalThis);
