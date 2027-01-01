<?php

/**
 * @file classes/ProvinceGuess.php
 *
 * @class ProvinceGuess
 *
 * @brief Suggests the province of an Indonesian institution from its name.
 *  Only a suggestion: an editor confirms it on the Accreditation recap page.
 *
 *  Order: institutions whose name does not tell (or misleads), then city and
 *  regency names, then names of provinces. Names that point to different
 *  provinces give no suggestion.
 */

namespace EducativeGate;

class ProvinceGuess
{
    /** Institutions: province => names (lower case) */
    private const INSTITUTIONS = [
        'Aceh' => ['syiah kuala', 'ar-raniry', 'ar raniry', 'malikussaleh', 'teuku umar', 'samudra', 'almuslim', 'serambi mekkah', 'getsempena', 'zawiyah cot kala', 'gajah putih'],
        'Sumatera Utara' => ['negeri medan', 'unimed', 'nommensen', 'quality berastagi', 'al washliyah', 'al-washliyah', 'pembangunan panca budi', 'dharmawangsa', 'syekh ali hasan'],
        'Sumatera Barat' => ['andalas', 'imam bonjol', 'bung hatta', 'mahmud yunus', 'sjech m. djamil djambek', 'sjech m djamil djambek', 'pgri sumatera barat', 'adzkia', 'eka sakti', 'dharmas indonesia'],
        'Riau' => ['pahlawan tuanku tambusai', 'sultan syarif kasim', 'suska riau', 'lancang kuning', 'islam riau', 'hang tuah pekanbaru', 'pasir pengaraian', 'abdurrab', 'islam kuantan singingi', 'rokania'],
        'Kepulauan Riau' => ['raja ali haji', 'riau kepulauan', 'universal batam', 'putera batam', 'ibnu sina batam', 'sultan abdurrahman'],
        'Jambi' => ['sulthan thaha', 'sultan thaha', 'batanghari jambi', 'merangin'],
        'Sumatera Selatan' => ['sriwijaya', 'raden fatah', 'bina darma', 'musi rawas', 'silampari', 'baturaja'],
        'Kepulauan Bangka Belitung' => ['bangka belitung', 'abdurrahman siddik'],
        'Bengkulu' => ['hazairin', 'fatmawati soekarno', 'fatmawati sukarno', 'dehasen'],
        'Lampung' => ['raden intan', 'sang bumi ruwa jurai', 'ma\'arif nu metro', 'jurai siwo'],
        'Banten' => ['universitas terbuka', 'terbuka university', 'syarif hidayatullah', 'sultan ageng tirtayasa', 'sultan maulana hasanuddin', 'pelita harapan', 'pamulang', 'bina bangsa', 'mathla\'ul anwar', 'buddhi dharma', 'setia budhi rangkasbitung'],
        'DKI Jakarta' => ['trisakti', 'uhamka', 'muhammadiyah prof. dr. hamka', 'muhammadiyah prof. dr. hamka', 'hamka', 'bina nusantara', 'binus', 'mercu buana', 'indraprasta', 'al-azhar indonesia', 'al azhar indonesia', 'atma jaya indonesia', 'esa unggul', 'ptiq', 'kristen indonesia', 'nahdlatul ulama indonesia', 'panca sakti bekasi jakarta'],
        'Jawa Barat' => ['universitas indonesia', 'pendidikan indonesia', 'indonesia university of education', 'padjadjaran', 'institut teknologi bandung', 'pasundan', 'sunan gunung djati', 'sunan gunung jati', 'siliwangi', 'singaperbangsa', 'gunadarma', 'pakuan', 'ibn khaldun', 'ibnu khaldun', 'suryakancana', 'swadaya gunung jati', 'syekh nurjati', 'galuh', 'ikip siliwangi', 'perjuangan tasikmalaya', 'buana perjuangan', 'wiralodra', 'telkom university', 'institut pertanian bogor', 'ipb university', 'majalengka', 'panca sakti bekasi'],
        'Jawa Tengah' => ['diponegoro', 'sebelas maret', 'jenderal soedirman', 'walisongo', 'kristen satya wacana', 'satya wacana', 'muria kudus', 'tidar', 'pekalongan', 'abdurrahman wahid', 'raden mas said', 'saifuddin zuhri', 'sultan agung', 'veteran bangun nusantara', 'slamet riyadi', 'dian nuswantoro', 'soegijapranata', 'sunan kudus', 'ivet', 'pancasakti tegal', 'sains al-qur\'an', 'sains al qur\'an', 'peradaban bumiayu', 'nahdlatul ulama al ghazali', 'an nuur purwodadi', 'widya dharma klaten'],
        'DI Yogyakarta' => ['gadjah mada', 'ahmad dahlan', 'sunan kalijaga', 'sanata dharma', 'sarjanawiyata tamansiswa', 'islam indonesia', 'aisyiyah yogyakarta', 'alma ata', 'mercu buana yogyakarta', 'atma jaya yogyakarta', 'cokroaminoto yogyakarta'],
        'Jawa Timur' => ['airlangga', 'brawijaya', 'sepuluh nopember', 'maulana malik ibrahim', 'sunan ampel', 'trunojoyo', 'nusantara pgri kediri', 'sayyid ali rahmatullah', 'kiai haji achmad siddiq', 'kh achmad siddiq', 'darussalam gontor', 'ciputra', 'wisnuwardhana', 'hasyim asy\'ari', 'zainul hasan', 'nurul jadid', 'ronggolawe', 'kanjuruhan', 'bhinneka pgri', 'pgri delta', 'islam raden rahmat', 'merdeka malang', 'dr. soetomo', 'qomaruddin', 'islam majapahit', 'argopuro'],
        'Bali' => ['ganesha', 'udayana', 'mahasaraswati', 'warmadewa', 'hindu negeri i gusti bagus sugriwa', 'dwijendra', 'triatma mulya', 'dhyana pura', 'mpu kuturan'],
        'Nusa Tenggara Barat' => ['hamzanwadi', 'mandalika', 'gunung rinjani', 'samawa', 'nggusuwaru', 'nahdlatul wathan'],
        'Nusa Tenggara Timur' => ['nusa cendana', 'katolik widya mandira', 'san pedro', 'flores', 'citra bakti', 'katolik indonesia santu paulus', 'santu paulus ruteng', 'timor', 'tribuana kalabahi'],
        'Kalimantan Barat' => ['tanjungpura', 'sultan muhammad syafiuddin', 'persada khatulistiwa'],
        'Kalimantan Selatan' => ['lambung mangkurat', 'antasari', 'kalimantan muhammad arsyad al banjari', 'muhammad arsyad al-banjari'],
        'Kalimantan Tengah' => ['palangka raya', 'palangkaraya', 'antakusuma'],
        'Kalimantan Timur' => ['mulawarman', 'sultan aji muhammad idris', 'kutai kartanegara', 'widya gama mahakam'],
        'Kalimantan Utara' => ['borneo tarakan', 'kaltara'],
        'Sulawesi Utara' => ['sam ratulangi', 'dumoga'],
        'Gorontalo' => ['sultan amai', 'ichsan gorontalo', 'bina taruna'],
        'Sulawesi Tengah' => ['tadulako', 'datokarama', 'tompotika', 'alkhairaat'],
        'Sulawesi Barat' => ['sulawesi barat', 'al asyariah mandar', 'al-asyariah mandar'],
        'Sulawesi Selatan' => ['hasanuddin', 'alauddin', 'cokroaminoto palopo', 'bosowa', 'megarezky', 'patria artha', 'andi sudirman', 'andi matappa', 'universitas indonesia timur', 'kristen indonesia toraja', 'puangrimaggalatung', 'toraja'],
        'Sulawesi Tenggara' => ['halu oleo', 'haluoleo', 'sembilanbelas november', 'dayanu ikhsanuddin'],
        'Maluku' => ['pattimura', 'iqra buru', 'darussalam ambon'],
        'Maluku Utara' => ['khairun', 'bumi hijrah'],
        'Papua' => ['cenderawasih', 'cendrawasih', 'yapis papua'],
        'Papua Selatan' => ['musamus'],
        'Papua Barat' => ['caritas indonesia'],
        'Papua Barat Daya' => ['pendidikan muhammadiyah sorong', 'unimuda sorong', 'victory sorong'],
        'Papua Tengah' => ['satya wiyata mandala'],
        'Papua Pegunungan' => ['amal ilmiah'],
    ];

    /** Cities and regencies: province => names (lower case) */
    private const PLACES = [
        'Aceh' => ['banda aceh', 'lhokseumawe', 'langsa', 'meulaboh', 'bireuen', 'takengon', 'sigli', 'subulussalam', 'singkil'],
        'Sumatera Utara' => ['medan', 'pematangsiantar', 'pematang siantar', 'binjai', 'padangsidimpuan', 'padang sidempuan', 'padangsidempuan', 'tebing tinggi', 'sibolga', 'nias', 'deli serdang', 'kisaran', 'asahan', 'rantauprapat', 'labuhanbatu', 'langkat', 'mandailing natal', 'tapanuli', 'karo'],
        'Sumatera Barat' => ['padang', 'bukittinggi', 'payakumbuh', 'batusangkar', 'solok', 'pariaman', 'sawahlunto', 'pasaman', 'dharmasraya', 'padang panjang', 'painan'],
        'Riau' => ['pekanbaru', 'bangkinang', 'kampar', 'dumai', 'bengkalis', 'rokan hulu', 'rokan hilir', 'indragiri', 'tembilahan', 'rengat', 'siak', 'pelalawan', 'kuantan singingi', 'teluk kuantan'],
        'Kepulauan Riau' => ['batam', 'tanjungpinang', 'tanjung pinang', 'bintan', 'karimun', 'natuna', 'lingga'],
        'Jambi' => ['kerinci', 'sungai penuh', 'bungo', 'muaro jambi', 'sarolangun', 'tebo'],
        'Sumatera Selatan' => ['palembang', 'lubuklinggau', 'lubuk linggau', 'prabumulih', 'pagar alam', 'ogan ilir', 'indralaya', 'banyuasin', 'muara enim', 'lahat'],
        'Kepulauan Bangka Belitung' => ['pangkalpinang', 'pangkal pinang', 'belitung', 'bangka'],
        'Bengkulu' => ['curup', 'rejang lebong', 'manna'],
        'Lampung' => ['bandar lampung', 'metro', 'pringsewu', 'kotabumi', 'kalianda', 'tulang bawang'],
        'Banten' => ['tangerang', 'serang', 'cilegon', 'lebak', 'rangkasbitung', 'pandeglang', 'ciputat'],
        'DKI Jakarta' => ['jakarta'],
        'Jawa Barat' => ['bandung', 'bogor', 'depok', 'bekasi', 'cirebon', 'sukabumi', 'tasikmalaya', 'garut', 'cianjur', 'karawang', 'purwakarta', 'subang', 'sumedang', 'cimahi', 'ciamis', 'kuningan', 'indramayu', 'pangandaran', 'sumedang'],
        'Jawa Tengah' => ['semarang', 'surakarta', 'solo', 'salatiga', 'magelang', 'purwokerto', 'banyumas', 'kudus', 'pati', 'jepara', 'tegal', 'cilacap', 'klaten', 'boyolali', 'sukoharjo', 'wonogiri', 'karanganyar', 'sragen', 'kebumen', 'purworejo', 'wonosobo', 'temanggung', 'kendal', 'demak', 'grobogan', 'blora', 'rembang', 'pemalang', 'brebes', 'purbalingga', 'banjarnegara', 'ungaran', 'purwodadi'],
        'DI Yogyakarta' => ['yogyakarta', 'jogjakarta', 'sleman', 'bantul', 'gunungkidul', 'gunung kidul', 'wonosari', 'kulon progo', 'wates'],
        'Jawa Timur' => ['surabaya', 'malang', 'jember', 'kediri', 'madiun', 'blitar', 'tulungagung', 'ponorogo', 'pacitan', 'trenggalek', 'nganjuk', 'jombang', 'mojokerto', 'sidoarjo', 'gresik', 'lamongan', 'tuban', 'bojonegoro', 'ngawi', 'magetan', 'pasuruan', 'probolinggo', 'lumajang', 'bondowoso', 'situbondo', 'banyuwangi', 'bangkalan', 'sampang', 'pamekasan', 'sumenep', 'madura'],
        'Bali' => ['denpasar', 'singaraja', 'badung', 'gianyar', 'tabanan', 'buleleng', 'klungkung', 'karangasem'],
        'Nusa Tenggara Barat' => ['mataram', 'bima', 'sumbawa', 'dompu', 'lombok', 'selong', 'praya'],
        'Nusa Tenggara Timur' => ['kupang', 'ende', 'maumere', 'ruteng', 'bajawa', 'ngada', 'atambua', 'kefamenanu', 'waingapu', 'sumba', 'larantuka', 'manggarai', 'soe', 'alor'],
        'Kalimantan Barat' => ['pontianak', 'singkawang', 'sambas', 'sintang', 'ketapang', 'sanggau', 'mempawah', 'landak'],
        'Kalimantan Selatan' => ['banjarmasin', 'banjarbaru', 'martapura', 'amuntai', 'barabai', 'kandangan', 'kotabaru'],
        'Kalimantan Tengah' => ['sampit', 'pangkalan bun', 'kuala kapuas', 'muara teweh'],
        'Kalimantan Timur' => ['samarinda', 'balikpapan', 'bontang', 'tenggarong', 'kutai', 'berau', 'sangatta'],
        'Kalimantan Utara' => ['tarakan', 'tanjung selor', 'nunukan', 'malinau', 'bulungan'],
        'Sulawesi Utara' => ['manado', 'tondano', 'tomohon', 'bitung', 'kotamobagu', 'minahasa', 'sangihe'],
        'Sulawesi Tengah' => ['palu', 'luwuk', 'poso', 'toli-toli', 'tolitoli', 'banggai', 'morowali', 'parigi'],
        'Sulawesi Barat' => ['majene', 'mamuju', 'polewali', 'mamasa'],
        'Sulawesi Selatan' => ['makassar', 'makasar', 'parepare', 'pare-pare', 'palopo', 'watampone', 'bone', 'bulukumba', 'sinjai', 'maros', 'pangkep', 'sengkang', 'wajo', 'pinrang', 'sidrap', 'rappang', 'enrekang', 'gowa', 'jeneponto', 'bantaeng', 'selayar', 'luwu', 'soppeng'],
        'Sulawesi Tenggara' => ['kendari', 'baubau', 'bau-bau', 'buton', 'kolaka', 'muna', 'konawe', 'wakatobi'],
        'Maluku' => ['ambon', 'tual', 'namlea', 'masohi', 'saumlaki'],
        'Maluku Utara' => ['ternate', 'tidore', 'halmahera', 'tobelo'],
        'Papua' => ['jayapura', 'sentani', 'biak', 'serui'],
        'Papua Selatan' => ['merauke'],
        'Papua Barat' => ['manokwari', 'fakfak', 'kaimana'],
        'Papua Barat Daya' => ['sorong', 'raja ampat'],
        'Papua Tengah' => ['nabire', 'timika', 'mimika'],
        'Papua Pegunungan' => ['wamena', 'jayawijaya'],
    ];

    /** Other ways to write the name of a province */
    private const PROVINCE_ALIASES = [
        'north sumatra' => 'Sumatera Utara', 'north sumatera' => 'Sumatera Utara', 'sumatra utara' => 'Sumatera Utara',
        'west sumatra' => 'Sumatera Barat', 'west sumatera' => 'Sumatera Barat', 'sumatra barat' => 'Sumatera Barat',
        'south sumatra' => 'Sumatera Selatan', 'south sumatera' => 'Sumatera Selatan', 'sumatra selatan' => 'Sumatera Selatan',
        'riau islands' => 'Kepulauan Riau', 'west java' => 'Jawa Barat', 'central java' => 'Jawa Tengah', 'east java' => 'Jawa Timur',
        'west nusa tenggara' => 'Nusa Tenggara Barat', 'east nusa tenggara' => 'Nusa Tenggara Timur',
        'west kalimantan' => 'Kalimantan Barat', 'south kalimantan' => 'Kalimantan Selatan', 'central kalimantan' => 'Kalimantan Tengah',
        'east kalimantan' => 'Kalimantan Timur', 'north kalimantan' => 'Kalimantan Utara', 'north sulawesi' => 'Sulawesi Utara',
        'central sulawesi' => 'Sulawesi Tengah', 'south sulawesi' => 'Sulawesi Selatan', 'west sulawesi' => 'Sulawesi Barat',
        'southeast sulawesi' => 'Sulawesi Tenggara', 'north maluku' => 'Maluku Utara', 'west papua' => 'Papua Barat',
        'southwest papua' => 'Papua Barat Daya', 'south papua' => 'Papua Selatan', 'central papua' => 'Papua Tengah',
        'highland papua' => 'Papua Pegunungan',
    ];

    /** Province of the institution, or '' when the name does not tell. */
    public static function of(string $affiliation): string
    {
        $text = ' ' . str_replace(['’', '‘', '`'], "'", mb_strtolower($affiliation)) . ' ';
        $names = self::PROVINCE_ALIASES;
        foreach (Provinces::NAMES as $name) {
            $names[mb_strtolower($name)] = $name;
        }
        foreach ([self::flat(self::INSTITUTIONS), self::flat(self::PLACES), $names] as $list) {
            $found = self::match($text, $list);
            if ($found) {
                return count($found) === 1 ? key($found) : '';
            }
        }
        return '';
    }

    /** Names found in the text, the longest first; a name inside a longer one does not count. @return array<string,true> provinces */
    private static function match(string $text, array $list): array
    {
        uksort($list, function ($a, $b) { return strlen((string) $b) - strlen((string) $a); });
        $found = [];
        foreach ($list as $name => $province) {
            $re = '/(?<![\p{L}\p{N}])' . preg_quote((string) $name, '/') . '(?![\p{L}\p{N}])/u';
            if (strpos($text, (string) $name) !== false && preg_match($re, $text)) {
                $found[$province] = true;
                $text = preg_replace($re, ' | ', $text);
            }
        }
        return $found;
    }

    private static function flat(array $byProvince): array
    {
        $out = [];
        foreach ($byProvince as $province => $names) {
            foreach ($names as $name) {
                $out[$name] = $province;
            }
        }
        return $out;
    }
}
