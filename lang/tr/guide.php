<?php

declare(strict_types=1);

/*
 * "Bu ekran hakkında": her ekranın üstünde, ne gösterdiğini, rakamların nereden geldiğini ve
 * burada ne yapılabileceğini anlatan kısa rehber. Anahtar, ekranın rota adıdır.
 */
return [
    'title' => 'Bu ekran hakkında',
    'more' => 'Ayrıntılar',
    'less' => 'Gizle',
    'shows' => 'Burada ne var',
    'source' => 'Rakamlar nereden geliyor',
    'actions' => 'Neler yapabilirsiniz',

    'form' => [
        'summary' => 'Kayıt formu: alanları doldurup kaydedin. "İsteğe bağlı" yazan alanlar boş bırakılabilir.',
        'shows' => 'Kaydın tüm alanları; açılır listelerde arama yapabilirsiniz.',
        'source' => 'Para tutarları ondalık hassasiyetle, miktarlar temel birimde, saatler UTC olarak saklanır; ekranda şirket ayarlarına göre gösterilir.',
        'actions' => 'Kaydedin veya vazgeçin. Her kayıt değişikliği denetim kaydına yazılır.',
    ],

    'live' => [
        'show' => [
            'summary' => 'Şu anda yürüyen her işin canlı özeti: hangi gemi nerede, hangi sözleşmeyle, ne kadarı bitti, ne oluyor.',
            'shows' => 'Filo haritası; her yürüyen operasyon için rota, yaşam döngüsü, tahliye ilerleme halkası, son 24 saatin hızı, starya ve sürastarya, bağlı sözleşmeler, son SOF olayları, kamyonlar, istisnalar ve geminin son konumu; ardından sıradaki operasyonlar ve son 30 günde bitenler.',
            'source' => 'Her rakam operasyon ekranının kullandığı servislerden okunur (ilerleme, starya, uyarılar). Konum üçüncü taraf AIS verisidir. Para yalnızca finans yetkisi olanlara gösterilir.',
            'actions' => 'Bir gemiye veya karta tıklayarak operasyonu açın. Sayfa açık kaldığı sürece her 2 dakikada kendini yeniler.',
        ],
    ],

    'dashboard' => [
        'summary' => 'Şirketin kısa özeti: seçilen dönemde ne bitti, ne sürüyor, sahaya ne kadar yük ulaştı ve şu anda neye bakmanız gerekiyor.',
        'shows' => 'Biten ve süren operasyon sayısı, sahaya teslim edilen yük ve kamyon seferleri, önceki aynı dönemle karşılaştırma, son on iki ayın grafiği ve açık istisnalar, talepler, zaman aşımları ve onay bekleyen faturalar.',
        'source' => 'Her rakam kendi modülünden okunur: teslimat kantar kayıtlarından, talepler dosyalardan, para tutarları faturalardan ve maliyetlerden. Para tutarları yalnızca finans yetkisi olan kullanıcılara gösterilir.',
        'actions' => 'Dönemi (ay, çeyrek, yıl, son 12 ay) değiştirin; bir rakama tıklayarak arkasındaki listeye gidin.',
    ],
    'executive' => [
        'show' => [
            'summary' => 'Yönetim için tüm portföy tek ekranda: süren operasyonlar, açık riskler ve paranın nerede beklediği.',
            'shows' => 'Süren operasyonlar ve yoldaki yük, önem derecesine göre açık istisnalar, talepler ve son tarihleri, işleyen sürastarya, karar bekleyen faturalar ve biten operasyonların sonucu. Altta, yapay zekânın bu rakamları yorumlayan okuması.',
            'source' => 'Rakamlar operasyon, mutabakat, starya, talep ve finans servislerinden hesaplanır; yapay zekâ yalnızca bu rakamları yorumlar, hesap yapmaz. Okumada geçen her iddia alttaki olgu listesindeki bir kimliğe atıf yapar.',
            'actions' => 'Bir kaleme tıklayarak ilgili operasyona veya talebe gidin; yapay zekâ açıksa okumayı yenileyin.',
        ],
    ],
    'operations' => [
        'index' => [
            'summary' => 'Şirketin tüm gemi operasyonları; dikkat isteyenler listenin başında.',
            'shows' => 'Her operasyonun referansı, gemisi, yükü, rotası, durumu, ilerlemesi ve açık istisna sayısı. Eksik bilgi (gemi, ETA, acente) veya açık risk taşıyan operasyonlar işaretlenir.',
            'source' => 'Durum, operasyonun kayıtlı durum makinesinden; ilerleme kantar ve olgu tutanağı kayıtlarından gelir.',
            'actions' => 'Filtreleyin, yeni operasyon açın, listeyi filtreleriyle birlikte Excel/CSV olarak indirin.',
        ],
        'show' => [
            'summary' => 'Operasyonun komuta merkezi: nerede olduğu, ne kadar yükün indiği, ne zaman biteceği ve neyin para kaybettirdiği.',
            'shows' => 'Yaşam döngüsü şeridi (hangi adımda, sırada ne var), tahliye edilen miktar ve oran, tahmini bitiş, sürastarya ve finansal risk, gemi bazında gemi → kamyon → saha zinciri ve haritası, liman olayları, taraflar, sözleşmeler, belgeler ve durum geçmişi.',
            'source' => 'İlerleme liman kantarı kayıtlarından, süreler olgu tutanağından, risk tutarları mutabakat ve starya hesaplarından gelir. Her rakamın yanında güven etiketi (Onaylı, Sörvey, Tahmini…) bulunur.',
            'actions' => 'Üstteki sekmelerle operasyonun her bölümüne geçin, sefer kaydedin, durumu ilerletin, belge yükleyin, gemi ekleyin.',
        ],
        'sof' => [
            'index' => [
                'summary' => 'Olgu tutanağı (SOF): geminin limana varışından ayrılışına kadar yaşanan her olay, limanın yerel saatiyle.',
                'shows' => 'Yükleme ve tahliye limanı için ayrı zaman çizelgeleri: varış, NOR, yanaşma, operasyon başlangıç ve bitişi, duruşlar (hava, arıza, tatil) ve bunların staryaya etkisi.',
                'source' => 'Kayıtlar liman ekibinin girişinden, belgeden yapay zekâ ile okunup onaylanan önerilerden veya içe aktarmadan gelir. Saatler liman saatiyle girilir, sistemde UTC saklanır.',
                'actions' => 'Olay ekleyin, düzeltin (gerekçe zorunlu, eski değer saklanır), belgeden zaman çizelgesi okutun.',
            ],
        ],
        'trips' => [
            'index' => [
                'summary' => 'Bu operasyonun kamyon (veya vagon, mavna) seferleri: limanda yüklenen ve sahaya teslim edilen her yük.',
                'shows' => 'Plaka, şoför, nakliyeci, hangi gemiden yüklendiği, liman ve varış kantar ağırlıkları, aradaki fark, fiş fotoğrafının doğrulama sonucu ve seferin durumu.',
                'source' => 'Ağırlıklar kantar fişlerinden (sahada telefondan, elle veya Excel içe aktarmayla) gelir; fotoğrafların konum ve zaman bilgisi otomatik kontrol edilir.',
                'actions' => 'Sefer kaydedin, çevrimdışı saha ekranını açın, Excel/CSV içe aktarın, listeyi indirin.',
            ],
            'capture' => [
                'summary' => 'Tek bir seferi hızlıca kaydetme ekranı: yükleme ve varış tartımları, plaka ve fiş fotoğrafı.',
                'shows' => 'Araç, şoför, gemi, kantar brüt/dara/net değerleri ve fiş numarası alanları.',
                'source' => 'Girdiğiniz değerler kantar fişinin kendisidir; fotoğraf yüklerseniz konum ve çekim zamanı otomatik doğrulanır.',
                'actions' => 'Seferi kaydedin; aynı plakaya veya fişe ait şüpheli kayıtlar istisna olarak işaretlenir.',
            ],
            'offline' => [
                'summary' => 'Sahada internet yokken çalışan telefon ekranı; kayıtlar cihazda bekler ve bağlantı gelince gönderilir.',
                'shows' => 'Yükleme ve varış formları, cihazda bekleyen kayıtlar ve eşitleme durumu.',
                'source' => 'Kayıtlar cihazda saklanır; aynı kayıt iki kez gönderilse bile sistem bir kez işler.',
                'actions' => 'Bağlantı olmadan sefer kaydedin, bağlantı gelince eşitleyin.',
            ],
            'imports' => [
                'create' => [
                    'summary' => 'Seferleri Excel veya CSV dosyasından toplu içe aktarma.',
                    'shows' => 'Önceki içe aktarmalar, satır sayıları ve hata raporları; yeni dosya yükleme formu.',
                    'source' => 'Dosya önce sütun eşleştirme ve doğrulamadan geçer, önizlemeden sonra kuyrukta işlenir. Aynı satır iki kez aktarılmaz.',
                    'actions' => 'Dosya yükleyin, sütunları eşleştirin, hataları indirin, aktarımı onaylayın.',
                ],
            ],
        ],
        'quantities' => [
            'index' => [
                'summary' => 'Geminin miktar kanıtları: konşimento, draft survey, gemi rakamları ve nem.',
                'shows' => 'Yükleme ve tahliye limanında her gemi için konşimento (BL) miktarı, bağımsız sörveyör draft survey sonuçları, gemi rakamları ve nem oranları; ayrıca limanın günlük tahliye raporları (acente, stevedor, sörveyör, terminal, kaptan) ve operasyonun kara lojistiği modeli.',
                'source' => 'Sörvey raporları ve konşimentodan girilir; düzeltmeler eski kaydı silmez, yerine geçer. Tahliye raporu varsa tahliye ilerlemesi, hız ve tahmini bitiş bu raporlardan hesaplanır — alıcı kendi kamyonlarıyla çekse bile.',
                'actions' => 'Yeni ölçüm kaydedin, bir ölçümü düzeltin, kaynak belgeyi bağlayın.',
            ],
        ],
        'anomalies' => [
            'index' => [
                'summary' => 'Bu operasyonda sistemin yakaladığı istisnalar.',
                'shows' => 'Tolerans dışı fire, takılmış sefer, kayıtsız plaka, aynı fişin veya fotoğrafın tekrar kullanılması, kapasite aşımı, eksik yükleme gibi bulgular; önem derecesi ve durumuyla.',
                'source' => 'Kurallar sefer, kantar ve fotoğraf kayıtları üzerinde saatlik ve her yeni kayıtta çalışır.',
                'actions' => 'İstisnayı inceleyin, kapatın (gerekçeyle) veya tek tıkla talep dosyasına çevirin.',
            ],
        ],
        'reconciliation' => [
            'show' => [
                'summary' => 'Miktar mutabakatı: "Yük nereye gitti, miktar tutuyor mu?" sorusunun cevabı.',
                'shows' => 'Konşimento ≈ draft survey ≈ kantar toplamı üçlü karşılaştırması, nemden arındırılmış (kuru ton) değerler, tolerans sınırı, sefer bazında farklar ve bunun para karşılığı.',
                'source' => 'Hesap, kayıtlı ölçümler üzerinde belirlenimci (deterministik) olarak yapılır; her çalıştırma girdileriyle birlikte saklanır, böylece sonradan aynı sonuç yeniden üretilebilir.',
                'actions' => 'Mutabakatı çalıştırıp kaydedin, bir farkın arkasındaki ölçüme inin, farktan talep açın.',
            ],
        ],
        'laytime' => [
            'show' => [
                'summary' => 'Starya ve sürastarya: gemi limanda sözleşmenin izin verdiğinden uzun kaldı mı ve bunun bedeli ne?',
                'shows' => 'Sayılan ve hariç tutulan süreler (hafta sonu, tatil, hava), kalan starya, sürastarya veya erken bitirme (despatch) tutarı, elle yapılan düzeltmeler ve hesap geçmişi.',
                'source' => 'Kurallar sözleşmeden (tahliye hızı, SHINC/SHEX, NOR süresi), olaylar olgu tutanağından gelir. Elle düzeltmeler gerekçe, kullanıcı ve eski/yeni değerle görünür kalır.',
                'actions' => 'Hesabı yenileyin, düzeltme yapın, hesaptan sürastarya talebi açın.',
            ],
        ],
        'costs' => [
            'index' => [
                'summary' => 'Operasyonun tüm maliyetleri, her biri kendi para biriminde.',
                'shows' => 'Navlun, liman, nakliye, sörvey, sürastarya gibi kalemler; kur, kaynağı ve tarihi; nakliyeci tarifesinden beklenen tutar.',
                'source' => 'Maliyetler elle girilir veya starya, talep ve onaylanan faturalardan otomatik türetilir.',
                'actions' => 'Maliyet ekleyin, kurunu belirleyin, türetilen kalemlerin kaynağına gidin.',
            ],
        ],
        'pnl' => [
            'summary' => 'Operasyonun sonucu (kâr/zarar): ne kazandırdı, ne kaybettirdi.',
            'shows' => 'Satış faturalarından gelir, alış sözleşmesinden yük maliyeti, diğer maliyetler, kur farkı satırı ve döviz pozisyonu. Kuru olmayan kalemler sıfır sayılmaz, ayrıca listelenir.',
            'source' => 'Her kalem kendi para biriminde tutulur ve işlem tarihindeki kayıtlı kurla raporlama para birimine çevrilir.',
            'actions' => 'Rapor tarihini değiştirin, eksik kurları tamamlayın, bir satırın kaynağına gidin.',
        ],
        'explanation' => [
            'summary' => '"Bu operasyonu açıkla": rakamların yapay zekâ ile sade dilde yorumu.',
            'shows' => 'İlerleme, miktarlar, mutabakat, starya, istisnalar, talepler ve sonuç olgu listesi ve bu olgulara atıf yapan yorum.',
            'source' => 'Yapay zekâ yalnızca bu olguları okur, hesap yapmaz; atıf yapmayan cevap reddedilir. Rakamlar değişince yorum "eski" olarak işaretlenir.',
            'actions' => 'Yorumu oluşturun veya yenileyin (yapay zekâ ayarlardan açıksa).',
        ],
    ],
    'anomalies' => [
        'index' => [
            'summary' => 'Tüm operasyonlardaki istisnalar: önce bakmanız gerekenler.',
            'shows' => 'Her istisnanın türü, önem derecesi, operasyonu, ilgili sefer veya kaydı ve durumu.',
            'source' => 'İstisnalar sefer, kantar, fotoğraf, fatura, zaman aşımı ve yaptırım kontrollerinden otomatik oluşur.',
            'actions' => 'Önem derecesine ve duruma göre filtreleyin, istisnayı açıp talebe çevirin veya gerekçeyle kapatın.',
        ],
    ],
    'invoices' => [
        'index' => [
            'summary' => 'Kestiğimiz ve aldığımız faturalar, karar bekleyenler önde.',
            'shows' => 'Satış ve alış faturaları, geçici/kesin ayrımı, tutar ve para birimi, durum; beklenen tutardan sapanlar işaretlenir.',
            'source' => 'Satış faturaları sözleşme fiyatı ve mutabık miktardan üretilir; nakliye faturaları tarifeye göre beklenen tutarla karşılaştırılır.',
            'actions' => 'Faturayı açın, inceleyin, onaylayın veya reddedin.',
        ],
        'show' => [
            'summary' => 'Tek bir faturanın satırları ve beklenen tutarla karşılaştırması.',
            'shows' => 'Satırlar, vergiler, kur ve kaynağı; nakliye faturalarında kategori bazında beklenen ve faturalanan tutar ve fark yüzdesi.',
            'source' => 'Beklenen tutar nakliyeci tarifesi ve gerçekleşen seferlerden hesaplanır.',
            'actions' => 'Onaylayın (fark varsa yazılı gerekçeyle), reddedin veya fazla faturadan talep açın.',
        ],
    ],
    'cases' => [
        'index' => [
            'summary' => 'Talepler ve vakalar: tespit edilen paranın geri alınma süreci.',
            'shows' => 'Eksik teslim, nakliyeci kaybı, sürastarya ve fazla fatura dosyaları; tespit edilen, talep edilen, üzerinde anlaşılan ve tahsil edilen tutarlar ve zaman aşımı tarihleri.',
            'source' => 'Dosyalar istisnalardan, mutabakat farklarından, starya hesaplarından veya faturalardan açılır.',
            'actions' => 'Dosya açın, duruma göre filtreleyin, son tarihi yaklaşanlara öncelik verin.',
        ],
        'show' => [
            'summary' => 'Tek bir talebin tüm geçmişi: kanıtlar, yazışmalar, tutarlar ve son tarih.',
            'shows' => 'Karşı taraf, kanıt paketi, yazışma kaydı, talep → anlaşma → tahsilat tutarları, gerekli belge listesi ve zaman aşımı geri sayımı.',
            'source' => 'Tutarlar dosyanın açıldığı kayıttan ve sizin girdiğiniz anlaşma/tahsilat bilgilerinden gelir.',
            'actions' => 'Kanıt ekleyin, not ve yazışma girin, durumu ilerletin, yapay zekâ ile talep mektubu taslağı hazırlayın.',
        ],
        'create' => [
            'summary' => 'Yeni talep dosyası açma.',
            'shows' => 'Tür, karşı taraf, operasyon, tutar ve açıklama alanları.',
            'source' => 'Bir istisnadan veya hesaptan açıldığında alanlar otomatik doldurulur.',
            'actions' => 'Bilgileri kontrol edip dosyayı açın.',
        ],
    ],
    'contracts' => [
        'index' => [
            'summary' => 'Alış, satış ve çarter sözleşmeleri.',
            'shows' => 'Sözleşme numarası, türü, karşı taraf, laycan, fiyat ve bağlı operasyonlar.',
            'source' => 'Şartlar elle girilir veya yüklenen sözleşmeden yapay zekâ ile önerilip onaylanır.',
            'actions' => 'Sözleşme ekleyin, açın, operasyonlara bağlayın.',
        ],
        'show' => [
            'summary' => 'Bir sözleşmenin yapılandırılmış şartları ve orijinal belgesi.',
            'shows' => 'Miktar, fiyat ve fiyat formülü, laycan, tahliye hızı, sürastarya/despatch oranları, zaman aşımı günü, bağlı operasyonlar ve belgeler.',
            'source' => 'Bu şartlar starya, mutabakat ve fatura hesaplarında doğrudan kullanılır.',
            'actions' => 'Şartları düzenleyin, belge yükleyin, belgeden şart okutun ve önerileri onaylayın.',
        ],
    ],
    'logistics' => [
        'assets' => [
            'index' => [
                'summary' => 'Nakliyecilerin araçları: kamyon, dorse, vagon, mavna, konteyner.',
                'shows' => 'Plaka veya numara, tür, nakliyeci, kapasite ve dara.',
                'source' => 'Kayıtlar elle girilir; kapasite aşımı ve kayıtsız plaka kontrolleri bu listeye dayanır.',
                'actions' => 'Araç ekleyin veya düzenleyin.',
            ],
        ],
        'drivers' => [
            'index' => [
                'summary' => 'Şoförler (sisteme giriş yapmazlar).',
                'shows' => 'Ad, nakliyeci, telefon ve kimlik numarasının son dört hanesi.',
                'source' => 'Kimlik numarası yalnızca şifreli özet olarak saklanır (KVKK).',
                'actions' => 'Şoför ekleyin, düzenleyin veya kişisel verisini anonimleştirin.',
            ],
        ],
        'carrier-rates' => [
            'index' => [
                'summary' => 'Nakliyeci tarifeleri: rota ve taşıma türüne göre birim fiyatlar.',
                'shows' => 'Nakliyeci, rota, taşıma türü, birim fiyat, para birimi ve geçerlilik tarihleri.',
                'source' => 'Bu tarifeler sefer başına beklenen maliyeti ve fatura kontrolünü belirler.',
                'actions' => 'Tarife ekleyin veya güncelleyin.',
            ],
        ],
    ],
    'counterparties' => [
        'index' => [
            'summary' => 'Çalıştığınız firmalar: tedarikçi, alıcı, armatör, acente, nakliyeci, sörveyör.',
            'shows' => 'Unvan, türler, ülke, vergi numarası ve yaptırım taraması durumu.',
            'source' => 'Firmalar elle girilir; yaptırım listesi tanımlıysa düzenli olarak taranır.',
            'actions' => 'Firma ekleyin, arayın, listeyi indirin.',
        ],
        'show' => [
            'summary' => 'Bir firmanın kartı.',
            'shows' => 'İletişim bilgileri ve kişiler, birlikte yürütülen operasyonlar, sözleşmeler ve yaptırım taraması sonuçları.',
            'source' => 'Tarama sonuçları kullanılan listenin sürümüyle birlikte saklanır; temiz sonuçlar da kaydedilir.',
            'actions' => 'Bilgileri düzenleyin, kişi ekleyin, bir eşleşmeyi gerekçeyle temizleyin.',
        ],
    ],
    'commodities' => [
        'index' => [
            'summary' => 'Yük tanımları: hangi ürünü nasıl ölçtüğünüz ve ne kadar fireyi normal saydığınız.',
            'shows' => 'Ürün adı, yük tipi (dökme, torbalı, sıvı…), ana ölçü birimi, nem ve kalite takibi.',
            'source' => 'Ortak şablonlardan gelir veya şirketinize özel tanımlanır.',
            'actions' => 'Yük tanımı ekleyin, tolerans profillerini düzenleyin.',
        ],
        'show' => [
            'summary' => 'Bir yük tanımının ölçüm kuralları ve tolerans profilleri.',
            'shows' => 'Yük tipi, ölçü birimi, nem/kalite ayarları ve rota bazında beklenen fire sınırları.',
            'source' => 'Mutabakat ve istisna kuralları bu toleransları kullanır.',
            'actions' => 'Tanımı düzenleyin, rota için tolerans ekleyin.',
        ],
    ],
    'vessels' => [
        'index' => [
            'summary' => 'Çalıştığınız gemiler.',
            'shows' => 'Gemi adı, IMO, bayrak, tip ve tonaj bilgileri.',
            'source' => 'Elle girilir; IMO kontrol hanesi doğrulanır.',
            'actions' => 'Gemi ekleyin veya açın.',
        ],
        'show' => [
            'summary' => 'Bir geminin kaydı: seferleri, performansı ve son konumu.',
            'shows' => 'Taşıdığı yükler, tahliye hızları, açık istisnalar, starya maliyeti, seferlerin sonucu, son bilinen konum haritası ve yaptırım taraması.',
            'source' => 'Konum üçüncü taraf AIS verisidir ve hiçbir hesaba girmez; diğer rakamlar operasyon servislerinden okunur.',
            'actions' => 'Gemi bilgilerini düzenleyin, ilgili operasyonlara gidin.',
        ],
    ],
    'ports' => [
        'index' => [
            'summary' => 'Limanlar ve saat dilimleri.',
            'shows' => 'UN/LOCODE, ülke ve saat dilimi; ortak liste ve şirketinize özel limanlar.',
            'source' => 'Olgu tutanağı saatleri bu limanın saat dilimine göre yorumlanır.',
            'actions' => 'Liman ekleyin veya açın.',
        ],
        'show' => [
            'summary' => 'Bir limanın bilgileri ve bu limandaki operasyonlar.',
            'shows' => 'Kod, ülke, saat dilimi ve limana uğrayan operasyonlar.',
            'source' => 'Ortak liman listesinden veya şirket tanımından gelir.',
            'actions' => 'Şirkete özel limanları düzenleyin.',
        ],
    ],
    'notifications' => [
        'index' => [
            'summary' => 'Size gelen bildirimler.',
            'shows' => 'Zaman aşımı uyarıları, atamalar ve sistemden gelen diğer bildirimler.',
            'source' => 'Bildirimler zamanlanmış kontroller ve diğer kullanıcıların işlemleriyle oluşur.',
            'actions' => 'Bildirimi açın, okundu olarak işaretleyin.',
        ],
    ],
    'search' => [
        'summary' => 'Tek kutudan arama: plaka, referans, fatura numarası, gemi veya firma.',
        'shows' => 'Yalnızca açma yetkiniz olan kayıtlar listelenir.',
        'source' => 'Arama şirketinizin kayıtlarıyla sınırlıdır.',
        'actions' => 'Herhangi bir ekranda "/" tuşuna basarak aramaya geçin.',
    ],
    'ai-proposals' => [
        'show' => [
            'summary' => 'Sözleşmeden yapay zekâ ile okunan şartlar; her biri onayınızı bekler.',
            'shows' => 'Önerilen her şart, okunduğu cümle ve önerilen değer.',
            'source' => 'Yapay zekâ önerir, siz onaylarsınız; karar verilmemiş alan varken hiçbir şey yazılmaz.',
            'actions' => 'Her alanı kabul edin, düzenleyin veya reddedin, sonra uygulayın.',
        ],
    ],
    'sof-proposals' => [
        'show' => [
            'summary' => 'Belgeden okunan olgu tutanağı olayları; her biri onayınızı bekler.',
            'shows' => 'Önerilen olay türü, liman tarafı, liman yerel saati ve okunduğu satır.',
            'source' => 'Onaylanan olaylar zaman çizelgesine "yapay zekâ çıkarımı" güveniyle eklenir.',
            'actions' => 'Olayları tek tek onaylayın veya düzeltin.',
        ],
    ],
    'trip-imports' => [
        'show' => [
            'summary' => 'Bir içe aktarmanın ayrıntısı.',
            'shows' => 'Sütun eşleştirmesi, doğrulama sonuçları, önizleme, hatalı satırlar ve aktarılan sefer sayısı.',
            'source' => 'Dosyadaki her satır parmak iziyle saklanır; aynı satır tekrar aktarılmaz.',
            'actions' => 'Eşleştirmeyi düzeltin, hata raporunu indirin, aktarımı onaylayın.',
        ],
    ],
    'settings' => [
        'hub' => [
            'summary' => 'Günlük işten çok kurulumla ilgili tüm ayarlar tek yerde.',
            'shows' => 'Şirket, üyeler ve roller, kurlar, olgu tutanağı olay tipleri, bağlantılar (e-postayla belge, muhasebe aktarımı, yapay zekâ) ve denetim kaydı.',
            'source' => 'Yalnızca yetkiniz olan ayarlar gösterilir.',
            'actions' => 'Bir ayar alanını açın.',
        ],
        'company' => [
            'edit' => [
                'summary' => 'Şirketin bölgesel ayarları.',
                'shows' => 'Şirket adı, raporlama para birimi, varsayılan saat dilimi, dil ve ölçü birimleri.',
                'source' => 'Bu ayarlar tüm ekranlarda gösterimi belirler; hesaplar her zaman temel birim ve UTC ile yapılır.',
                'actions' => 'Ayarları değiştirip kaydedin.',
            ],
        ],
        'members' => [
            'index' => [
                'summary' => 'Şirketin kullanıcıları ve bekleyen davetler.',
                'shows' => 'Üyeler, rolleri, durumları ve gönderilmiş davetler.',
                'source' => 'Her üyenin yetkisi atanan rollerden gelir.',
                'actions' => 'Üye davet edin, rol atayın, askıya alın veya yeniden etkinleştirin.',
            ],
            'edit' => [
                'summary' => 'Bir üyenin rolleri ve durumu.',
                'shows' => 'Atanmış roller ve üyelik durumu.',
                'source' => 'Kendi yetkinizden fazlasını kimseye veremezsiniz.',
                'actions' => 'Rolleri değiştirin, üyeliği askıya alın.',
            ],
        ],
        'invitations' => [
            'create' => [
                'summary' => 'Şirkete yeni kullanıcı davet etme.',
                'shows' => 'E-posta ve rol alanları.',
                'source' => 'Davet imzalı bir bağlantıyla e-postayla gönderilir.',
                'actions' => 'Daveti gönderin.',
            ],
        ],
        'roles' => [
            'index' => [
                'summary' => 'Roller ve yetkiler.',
                'shows' => 'Sistem rolleri ve şirkete özel roller, her birinin kullanıcı sayısı.',
                'source' => 'Ekranlar rol adına değil yetkiye bakar.',
                'actions' => 'Özel rol oluşturun veya düzenleyin.',
            ],
            'show' => [
                'summary' => 'Bir rolün yetkileri.',
                'shows' => 'Modüllere göre gruplanmış yetkiler ve bu role sahip üyeler.',
                'source' => 'Sistem rolleri değiştirilemez; özel roller düzenlenebilir.',
                'actions' => 'Özel rolü düzenleyin.',
            ],
        ],
        'exchange-rates' => [
            'index' => [
                'summary' => 'Döviz kurları: kaynağı ve tarihiyle.',
                'shows' => 'Para birimi çiftleri, kur, kaynak (TCMB, banka, elle) ve tarih.',
                'source' => 'Kur beslemesi tanımlıysa günlük çekilir; elle de eklenebilir. Kur yoksa çevrim yapılmaz.',
                'actions' => 'Kur ekleyin, beslemeden güncel kurları çekin.',
            ],
        ],
        'sof-event-types' => [
            'index' => [
                'summary' => 'Olgu tutanağında kullanılan olay tipleri.',
                'shows' => 'Sistem olay tipleri ve şirketinize özel tipler; her birinin staryaya etkisi.',
                'source' => 'Starya hesabı, olayın tipine göre süreyi sayar veya hariç tutar.',
                'actions' => 'Şirkete özel olay tipi ekleyin.',
            ],
        ],
        'ai' => [
            'index' => [
                'summary' => 'Yapay zekâ bağlantısı, bütçesi ve kullanımı.',
                'shows' => 'Sağlayıcı durumu, bağlantı testi, aylık bütçe ve bu ayki harcama, son çağrılar.',
                'source' => 'Her çağrı token, maliyet ve süresiyle kaydedilir; bütçe aşılacaksa çağrı reddedilir.',
                'actions' => 'Bağlantıyı test edin, bütçeyi ayarlayın.',
            ],
        ],
        'audit' => [
            'index' => [
                'summary' => 'Denetim kaydı: sistemdeki her değişiklik, kim, ne zaman, neyi değiştirdi.',
                'shows' => 'Olay, kullanıcı, kayıt, eski ve yeni değerler.',
                'source' => 'Kayıtlar birbirine hash zinciriyle bağlıdır; sonradan değiştirilemez ve günlük olarak doğrulanır.',
                'actions' => 'Kullanıcıya, kayıt türüne ve tarihe göre filtreleyin.',
            ],
        ],
    ],
    'account' => [
        'profile' => [
            'summary' => 'Kendi hesabınız.',
            'shows' => 'Ad, e-posta, dil, saat dilimi, parola ve iki adımlı doğrulama.',
            'source' => 'Saat dilimi tercihiniz şirket varsayılanının önüne geçer.',
            'actions' => 'Bilgilerinizi güncelleyin, iki adımlı doğrulamayı açın.',
        ],
    ],
    'erp-exports' => [
        'index' => [
            'summary' => 'Muhasebe aktarımı: kesinleşmiş fatura ve maliyetlerin ERP\'ye gönderilmesi.',
            'shows' => 'Hazırlanan ve gönderilen paketler, içerdikleri kayıtlar ve imzaları.',
            'source' => 'Her kayıt yalnızca bir kez gönderilir; tekrar gönderim aynı baytları gönderir.',
            'actions' => 'Paket hazırlayın, indirin veya uç noktaya gönderin.',
        ],
    ],
    'inbound-mail' => [
        'index' => [
            'summary' => 'E-postayla gelen belgeler.',
            'shows' => 'Şirketinize özel adrese gelen e-postalar, ekleri ve hangi kayda dosyalandıkları.',
            'source' => 'Konudaki referans açıksa otomatik dosyalanır; değilse bir kişinin dosyalamasını bekler.',
            'actions' => 'Bekleyen ekleri doğru operasyona veya dosyaya bağlayın.',
        ],
    ],
    'reports' => [
        'index' => [
            'summary' => 'Analiz raporları: kârlılık, nakliyeciler, sürastarya ve talepler, fire.',
            'shows' => 'Her rapor için neyi okuduğunu ve hangi sorulara cevap verdiğini anlatan bir kart.',
            'source' => 'Her rapor operasyon ekranlarının kullandığı kayıtlardan hesaplanır (K/Z, kantar, starya, talepler); bu yüzden hiçbir rapor onlarla çelişmez.',
            'actions' => 'Bir rapor açın; her biri döneme göre filtrelenir ve CSV olarak indirilir.',
        ],
        'profitability' => [
            'summary' => 'Biten operasyonlar yüke, alıcıya, rotaya ve aya göre ne kazandırdı; bir tonun fiyatı nereye gidiyor.',
            'shows' => 'Gruplara göre sonuç ve marj, ton başına satış fiyatına karşı her maliyet bloğu, en iyi ve en zayıf seferler, aylık sonuç grafiği ve rakamların arkasındaki her sefer.',
            'source' => 'Her operasyon kendi sonuç (K/Z) hesabıyla, her satır kaydedildiği kurla okunur; ton, faturalanan miktardır. Kuru olmayan satırlar sıfır sayılmaz, ayrıca listelenir.',
            'actions' => 'Dönemi veya yükü değiştirin, bir seferin sonucunu açın, seferleri CSV olarak indirin.',
        ],
        'carriers' => [
            'summary' => 'Her nakliyecinin performansı: fire, tolerans dışı ve takılan seferler, istisnalar ve tarifeye göre faturalar.',
            'shows' => 'Her nakliyeci için not (A–D), puan, taşıma firesi, kurala göre istisnalar ve finans yetkisiyle faturalanan-beklenen karşılaştırması.',
            'source' => 'Dönemde yola çıkan seferlerin kantar kayıtları, istisna motorunun bulguları ve faturaların nakliyeci tarifesiyle kontrolü. Not kuralı sayfada yazılıdır.',
            'actions' => 'Dönemi değiştirin, nakliyecinin kartını açın, karneyi CSV olarak indirin.',
        ],
        'demurrage' => [
            'summary' => 'Limanda geçen zamanın nerede paraya dönüştüğü, nedeni ve talep ettiğimizin ne kadarının geri geldiği.',
            'shows' => 'Sözleşme yönüne göre her liman ziyaretinin sürastarya ve despatch\'i, nedene göre kayıp zaman, limana göre toplamlar, talep hunisi ve bize karşı talepler.',
            'source' => 'Her liman ziyaretinin son kayıtlı laytime hesabı, olgu tutanağındaki yük operasyonu dışı süreler ve dönemde açılan talep dosyaları.',
            'actions' => 'Dönemi değiştirin, bir hesabı açın, liman ziyaretlerini CSV olarak indirin.',
        ],
        'transit-loss' => [
            'summary' => 'Liman ile varış arasında ne kadar yük kayboluyor ve nerede.',
            'shows' => 'Aya, nakliyeciye, rotaya ve yüke göre fire oranı; tolerans dışı seferler.',
            'source' => 'Hem liman hem varış kantar neti olan teslim edilmiş seferler; geçersiz kılınan tartımlar hariç.',
            'actions' => 'Dönem, yük veya nakliyeciye göre filtreleyin; tüm grupları CSV olarak indirin.',
        ],
    ],
];
