// El Izi - site ve yonetim sayfasinin ortak yardimcilari
(function (w) {
  "use strict";
  var I = {
    yumak: '<circle cx="12" cy="12" r="9"/><path d="M5.5 6.5c4.5.5 9.5 5 11 13.5M3.2 13.5c4.8-1.2 10 .5 13.6 5.7M9.5 3.4c3 3.3 5.4 9.6 5 17.2M20.6 9C16 8.5 10 10.6 5.4 17"/>',
    igne: '<path d="M20.5 3.5L8 16"/><path d="M18 4.2l1.8 1.8"/><path d="M8 16c-2.5 2.5-5.5 2.6-5.3.2.2-2.6 4.3-3.6 6.6-1 2.2 2.4.4 6.3-3.3 5.8"/>',
    taki: '<path d="M4 3.5c0 6.5 3.6 10.5 8 10.5s8-4 8-10.5"/><path d="M12 14l-3.2 3.4L12 21.5l3.2-4.1z"/><circle cx="7" cy="10" r=".6"/><circle cx="17" cy="10" r=".6"/>',
    canta: '<path d="M4.5 8h15l-1.2 12.5a1 1 0 0 1-1 .9H6.7a1 1 0 0 1-1-.9z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/><path d="M9 12.5a3 3 0 0 0 6 0"/>',
    makas: '<circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M20 4L8.1 15.9M14.5 14.5L20 20M8.1 8.1L12 12"/>',
    kalp: '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21l7.8-7.5 1-1.1a5.5 5.5 0 0 0 0-7.8z"/>',
    cicek: '<circle cx="12" cy="12" r="2.5"/><path d="M12 9.5C9.8 6.2 10 3 12 3s2.2 3.2 0 6.5M14.5 12c3.3-2.2 6.5-2 6.5 0s-3.2 2.2-6.5 0M12 14.5c2.2 3.3 2 6.5 0 6.5s-2.2-3.2 0-6.5M9.5 12C6.2 14.2 3 14 3 12s3.2-2.2 6.5 0"/>',
    firca: '<path d="M18.4 2.6l3 3-8.6 8.6-3-3z"/><path d="M9.8 11.2c-3-.4-5.3 1.6-5.3 4.8 0 1.2-1 2-2 2 2.4 2.6 7.6 2.4 9.4-.6.9-1.6.8-3.4-.1-4.3"/>',
    yildiz: '<path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/>',
    ev: '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>'
  };
  var IKON_ADLARI = { yumak: "Yumak", igne: "İğne iplik", taki: "Takı", canta: "Çanta", makas: "Makas", kalp: "Kalp", cicek: "Çiçek", firca: "Fırça", yildiz: "Yıldız", ev: "Ev" };
  var RENKLER = ["#ef5486", "#f06a25", "#f9ac1b", "#8dc63f", "#3fbfc8", "#2190cf", "#7c3fa3", "#36526c"];
  var AYLAR = ["Ocak", "Şubat", "Mart", "Nisan", "Mayıs", "Haziran", "Temmuz", "Ağustos", "Eylül", "Ekim", "Kasım", "Aralık"];
  function ikon(ad) { return '<svg viewBox="0 0 24 24" aria-hidden="true">' + (I[ad] || I.kalp) + "</svg>"; }
  function tarihParca(t) { var p = String(t || "").split("-"); return { g: +p[2] || 1, a: (+p[1] || 1) - 1, y: +p[0] || 2000 }; }
  function tarihYaz(t) { var p = tarihParca(t); return p.g + " " + AYLAR[p.a] + " " + p.y; }
  function bugun() { var d = new Date(); return d.getFullYear() + "-" + ("0" + (d.getMonth() + 1)).slice(-2) + "-" + ("0" + d.getDate()).slice(-2); }
  // Duz metni guvenli sekilde paragraflara ve baglantilara cevirir (HTML calistirilmaz)
  function metinYaz(kap, metin) {
    kap.textContent = "";
    String(metin || "").split(/\n\s*\n/).forEach(function (par) {
      if (!par.trim()) return;
      var p = document.createElement("p");
      par.split("\n").forEach(function (satir, i) {
        if (i) p.appendChild(document.createElement("br"));
        satir.split(/(https?:\/\/[^\s<>"]+)/g).forEach(function (s, j) {
          if (j % 2) { var a = document.createElement("a"); a.href = s; a.textContent = s.replace(/^https?:\/\//, ""); a.target = "_blank"; a.rel = "noopener noreferrer"; p.appendChild(a); }
          else if (s) p.appendChild(document.createTextNode(s));
        });
      });
      kap.appendChild(p);
    });
  }
  function el(etiket, sinif, yazi) { var e = document.createElement(etiket); if (sinif) e.className = sinif; if (yazi != null) e.textContent = yazi; return e; }
  function resimYolu(ad) { return "yuklemeler/" + ad; }
  w.ELIZI = { ikon: ikon, IKONLAR: Object.keys(I), IKON_ADLARI: IKON_ADLARI, RENKLER: RENKLER, AYLAR: AYLAR, tarihParca: tarihParca, tarihYaz: tarihYaz, bugun: bugun, metinYaz: metinYaz, el: el, resimYolu: resimYolu };
})(window);
