#!/usr/bin/env python3
"""
categorize_library.py — Online-backed + tag-aware 8-category music classifier for MSpot.

Baseline categories (100% of tracks assigned strictly to one of these 8):
  - pop
  - hiphop
  - trap
  - gospel
  - amapiano
  - country
  - traditional zimbabwe
  - other

Pipeline:
  1. Adds `category` column + index to /var/www/html/mspot/data/mspot.db if missing.
  2. Layer 1: Curated high-precision artist/folder/keyword rules (handles Zimbabwean,
     Amapiano, Gospel, Trap, Country, Reggae/Other cleanly).
  3. Layer 2: Live online iTunes Search API (+ Deezer API fallback) lookups by cleaned
     artist + song title (deduplicated & persisted in data/genre_online_cache.json).
  4. Layer 3: Embedded ID3/MP4/FLAC genre tag fallback via mutagen.
  5. Layer 4: Clean 'other' default guarantee + WAL checkpoint & 0666 permissions.
"""
import concurrent.futures
import json
import os
import re
import socket
import sqlite3
import threading
import time
import urllib.parse
from collections import Counter
import requests
from mutagen import File as MutagenFile

# Force IPv4 DNS resolution so campus Wi-Fi never stalls on IPv6 AAAA timeouts
_orig_getaddrinfo = socket.getaddrinfo
def _ipv4_getaddrinfo(*args, **kwargs):
    res = _orig_getaddrinfo(*args, **kwargs)
    v4 = [r for r in res if r[0] == socket.AF_INET]
    return v4 or res
socket.getaddrinfo = _ipv4_getaddrinfo

DB_PATH = "/var/www/html/mspot/data/mspot.db"
CACHE_PATH = "/var/www/html/mspot/data/genre_online_cache.json"

VALID_CATEGORIES = (
    "pop",
    "hiphop",
    "trap",
    "gospel",
    "amapiano",
    "country",
    "traditional zimbabwe",
    "other",
)

# ── LAYER 1: HIGH-PRECISION CURATED ARTIST & KEYWORD SETS ──

TRAD_ZIM_ARTISTS = [
    "oliver mtukudzi", "mtukudzi", "tuku", "thomas mapfumo", "mapfumo",
    "alick macheso", "macheso", "orchestra mberikwazvo", "leonard dembo",
    "simon chimbetu", "sulumani chimbetu", "chimbetu", "tongai moyo",
    "dehwa", "peter moyo", "leonard zhakata", "zhakata", "nicholas zacharia",
    "madzibaba", "khiama boys", "jah prayzah", "winky d", "killer t",
    "freeman", "hkd", "enzo ishall", "soul jah love", "sauro", "seh calaz",
    "tocky vibes", "nutty o", "poptain", "holy ten", "voltz jt", "saintfloew",
    "takura", "exq", "roki", "stunner", "ammara brown", "andy muridzo",
    "baba harare", "mbeu", "mokoomba", "bhundu boys", "four brothers",
    "marshall munhumumwe", "john chibadura", "system tazvida", "somandla ndebele",
    "cephas mashakada", "james chimombe", "biggie tembo", "stella chiweshe",
    "chiwoniso", "mbira dzenharira", "lovemore majaivana", "majaivana",
    "sandra ndebele", "jeys marabini", "ndolwane super sounds", "mark ngwazi",
    "jah signal", "bazooker", "dj fantan", "chillspot", "gemma griffiths",
    "baba shupi", "shinsoman", "kinna", "dadza d", "kinnah", "dobba don",
    "silent killer", "ras pompy", "master h", "blott", "blot", "levelz",
    "kambo boys", "nisha ts", "feli nandi", "selmor mtukudzi", "bryan k",
    "tamy moyo", "tammy moyo", "kazz", "shashl", "ori yeyo", "ndunge yut",
    "hosiah chipanga", "paul matavire", "system tazvida", "mitchell jambo",
    "four brothers", "ngwenya brothers", "pengaudzoke", "dt bio mudimba",
    "madlela skhobokhobo", "clement magwaza", "ndolwane", "martin sibanda",
    "hillzy", "chillmaster", "bagga", "talent machangi", "jnr spragga",
    "mbira", "sungura", "chimurenga", "zimdancehall", "museve", "zimbabwe",
]

GOSPEL_ARTISTS = [
    "zimpraise", "michael mahendere", "mahendere", "takesure zamar", "zamar",
    "charles charamba", "olivia charamba", "charamba", "fungisai", "mathias mhere",
    "blessing shumba", "mechanic manyeruke", "manyeruke", "dorcas moyo",
    "janet manyowa", "everton mlalazi", "sabastian magacha", "mai patai",
    "shingisai suluma", "bonnie deuschle", "celebration choir", "joyous celebration",
    "benjamin dube", "ntokozo mbambo", "spirit of praise", "winnie mashaba",
    "rebecca malope", "dr tumi", "hillsong", "elevation worship", "maverick city",
    "bethel music", "kirk franklin", "don moen", "sinach", "nathaniel bassey",
    "mercy chinwo", "travis greene", "tasha cobbs", "cece winans", "yolanda adams",
    "lauren daigle", "phil wickham", "brandon lake", "chris tomlin", "matt redman",
    "kari jobe", "casting crowns", "mercyme", "todd dulaney", "william mcdowell",
    "fred hammond", "marvin sapp", "tasha page", "israel houghton", "planetshakers",
    "jesus culture", "moses bliss", "ada ehi", "frank edwards", "dunsin oyekan",
    "theophilus sunday", "judikay", "guc", "minister guc", "lebo sekgobela",
    "sfiso ncwane", "solly mahlangu", "h lengthening", "sipho makhabane",
    "vusumuzi", "bethusile", "dumi mkokstad", "jumbo", "ayanda ntanzi",
    "kamohelo", "thina zungu", "mthunzi namba", "vashawn mitchell", "jonathan mcreynolds",
    "forrest frank", "tauren wells", "tobymac", "lecrae", "nf", # note: NF moved to hiphop below
    "chiyedza", "ufic choir", "zaoga", "apostolic faith", "methodist", "roman catholic",
    "bethesda apostolic church", "bethesda apostolic", "mambo dhuterere",
    "ellard cherayi", "sharon cherayi", "blessing jeduthun", "mpumi mtsweni",
    "hymn", "hymns", "praise and worship", "worship", "gospel",
]
GOSPEL_ARTISTS.remove("nf")

GOSPEL_TITLE_KEYWORDS = [
    "hallelujah", "alleluya", "yahweh", "jehovah", "jehova", "hosanna",
    "mwari", "jesu", "kristu", "nyasha dzenyu", "baba vedu", "ngarumbidzwe",
    "tinotenda mwari", "ndinokudza", "ndinokutungamirira", "ndiye mwari",
    "back to god", "amazing grace", "way maker", "reckless love", "goodness of god",
    "what a beautiful name", "oceans where feet may fail", "10 000 reasons",
    "praise the lord", "worship medley", "holy spirit", "king of kings",
    "worthy is the lamb", "in jesus name", "thank you lord", "glory to god",
]

AMAPIANO_ARTISTS = [
    "kabza de small", "dj maphorisa", "scorpion kings", "kelvin momo", "tyler icu",
    "focalistic", "vigro deep", "de mthuda", "mas musiq", "daliwonga", "young stunna",
    "sir trill", "musa keys", "uncle waffles", "mfr souls", "major league djz",
    "major league", "kamo mphela", "lady du", "dbn gogo", "boohle",
    "nkosazana daughter", "murumba pitch", "soa mattrix", "sha sha", "mellow & sleazy",
    "mellow sleazy", "titom", "yuppe", "toss", "felo le tee", "myztro", "busta 929",
    "mpura", "killer kau", "pabi cooper", "sam deep", "mawhoo", "sfarzo rtee",
    "mluusician", "ricky lenyora", "reece madlisa", "mr jazziq", "josiah de disciple",
    "semi tee", "kammu dee", "scotts maphuma", "cowboii", "zee nxumalo",
    "khalil harrison", "leemckrazy", "ch cco", "chcco", "visca", "stakev",
    "da muziqal chef", "mdu aka trp", "bongza", "nkulee 501", "skroef28",
    "dj jaivane", "dj stokie", "gaba cannal", "mthunzi", "sino msolo",
    "babalwa m", "stixx", "nvcho", "dj maphorisa", "tumelo za", "dj karri",
    "ceeka rsa", "djy biza", "9umba", "txc", "amapiano", "yanos", "tshwala bam",
    "mnike", "umlilo", "adiwele", "asibe happy", "izolo", "banyana", "amanikiniki",
    "john vuli gate", "mapara a jazz", "ntosh gazi", "makhadzi", "master kg",
    "nomcebo zikode", "jerusalema", "zakes bantwini", "osida", "lwa n dlunkulu",
    "mlindo the vocalist", "culoe de song", "kabza", "maphorisa",
    "inkabi zezwe", "sjava", "big zulu", "emtee", # note: Big Zulu/Emtee handled below
]
for _rm in ("big zulu", "emtee", "sjava"):
    if _rm in AMAPIANO_ARTISTS:
        AMAPIANO_ARTISTS.remove(_rm)

TRAP_ARTISTS = [
    "travis scott", "future", "metro boomin", "playboi carti", "lil baby",
    "21 savage", "gunna", "young thug", "migos", "quavo", "offset", "takeoff",
    "lil uzi vert", "roddy ricch", "pop smoke", "polo g", "lil durk", "king von",
    "nba youngboy", "youngboy never broke again", "kodak black", "gucci mane",
    "chief keef", "yeat", "don toliver", "destroy lonely", "ken carson",
    "juice wrld", "xxxtentacion", "ski mask", "trippie redd", "lil yachty",
    "rae sremmurd", "swae lee", "sheck wes", "key glock", "young dolph",
    "moneybagg yo", "pooh shiesty", "nle choppa", "dababy", "lil tjay",
    "a boogie wit da hoodie", "a boogie", "fivio foreign", "central cee",
    "headie one", "megan thee stallion", "cardi b", "ice spice", "glorilla",
    "sexyy red", "flo milli", "latto", "6ix9ine", "lil pump", "tyga",
    "rich homie quan", "fetty wap", "desiigner", "lil tecca", "lil mosey",
    "lil skies", "ynw melly", "blueface", "roddy", "nardo wick", "est gee",
    "42 dugg", "baby keem", "nav", "pnb rock", "miguel", "yg", "ty dolla sign",
    "ty dolla ign", "lil nas x", "bigxthaplug", "bossman dlow", "ian",
    "french montana", "meek mill", "2 chainz", "waka flocka", "tory lanez",
]
if "miguel" in TRAP_ARTISTS:
    TRAP_ARTISTS.remove("miguel")

HIPHOP_ARTISTS = [
    "kendrick lamar", "j cole", "j. cole", "drake", "kanye west", "eminem",
    "jay z", "jay-z", "nas", "2pac", "tupac", "notorious b.i.g", "biggie",
    "snoop dogg", "dr dre", "dr. dre", "50 cent", "lil wayne", "nicki minaj",
    "tyler the creator", "asap rocky", "a$ap rocky", "kid cudi", "mac miller",
    "logic", "joyner lucas", "nf", "russ", "big sean", "rick ross", "wiz khalifa",
    "chance the rapper", "childish gambino", "outkast", "lauryn hill", "ice cube",
    "dmx", "busta rhymes", "missy elliott", "ludacris", "nelly", "ja rule",
    "flo rida", "pitbull", "post malone", "jack harlow", "dave", "stormzy",
    "j hus", "little simz", "skepta", "nasty c", "cassper nyovest", "aka",
    "emtee", "big zulu", "blxckie", "a-reece", "kwesta", "k.o", "sarkodie",
    "macklemore", "g-eazy", "machine gun kelly", "mgk", "cordae", "jid",
    "denzel curry", "joey bada$$", "vince staples", "schoolboy q", "pusha t",
    "jeezy", "t.i.", "ti", "akon", "tpain", "t-pain", "chris brown", "doja cat",
    "central cee", "g herbo", "freddie gibbs", "nipsey hussle", "wale",
    "fabolous", "jadakiss", "fat joe", "wu-tang", "method man", "redman",
    "ll cool j", "cypress hill", "public enemy", "n.w.a", "eazy-e", "nate dogg",
    "warren g", "xzibit", "chingy", "soulja boy", "bow wow", "chamillionaire",
    "lupe fiasco", "b.o.b", "yelawolf", "tech n9ne", "hopsin", "token", "dax",
]
if "chris brown" in HIPHOP_ARTISTS:
    HIPHOP_ARTISTS.remove("chris brown")
if "central cee" in HIPHOP_ARTISTS:
    HIPHOP_ARTISTS.remove("central cee")

COUNTRY_ARTISTS = [
    "morgan wallen", "luke combs", "zach bryan", "shaboozey", "chris stapleton",
    "luke bryan", "jason aldean", "kane brown", "jelly roll", "cody johnson",
    "bailey zimmerman", "lainey wilson", "megan moroney", "carrie underwood",
    "blake shelton", "tim mcgraw", "faith hill", "keith urban", "kenny chesney",
    "eric church", "thomas rhett", "florida georgia line", "dan + shay",
    "dan and shay", "old dominion", "zac brown band", "alan jackson",
    "george strait", "garth brooks", "johnny cash", "willie nelson",
    "dolly parton", "kenny rogers", "don williams", "shania twain",
    "reba mcentire", "brad paisley", "toby keith", "darius rucker",
    "miranda lambert", "kacey musgraves", "tyler childers", "oliver anthony",
    "hank williams", "randy travis", "patsy cline", "charley pride", "jim reeves",
    "jordan davis", "hardy", "ernest", "riley green", "parker mccollum",
    "ella langley", "dasha", "cole swindell", "brett young", "russell dickerson",
    "sam hunt", "scotty mccreery", "jon pardi", "midland", "brooks & dunn",
    "rascal flatts", "lady a", "lady antebellum", "little big town", "sugarland",
    "dierks bentley", "jake owen", "lee brice", "brantley gilbert", "kip moore",
    "dustin lynch", "billy currington", "chris young", "josh turner", "trace adkins",
    "vince gill", "dwight yoakam", "merle haggard", "waylon jennings", "george jones",
    "conway twitty", "loretta lynn", "tammy wynette", "martina mcbride", "trisha yearwood",
    "leann rimes", "sarah evans", "alison krauss", "gretchen wilson", "billy ray cyrus",
    "john denver", "glenn campbell", "glen campbell", "kris kristofferson",
]

POP_ARTISTS = [
    "taylor swift", "ed sheeran", "bruno mars", "the weeknd", "billie eilish",
    "dua lipa", "ariana grande", "justin bieber", "rihanna", "beyonce", "beyoncé",
    "adele", "coldplay", "maroon 5", "imagine dragons", "onerepublic", "sia",
    "katy perry", "lady gaga", "miley cyrus", "selena gomez", "shawn mendes",
    "charlie puth", "sam smith", "harry styles", "olivia rodrigo", "sabrina carpenter",
    "chappell roan", "benson boone", "teddy swims", "alex warren", "sombr",
    "artemas", "ravyn lenae", "gracie abrams", "tate mcrae", "hozier",
    "lewis capaldi", "noah kahan", "sza", "lana del rey", "lorde", "halsey",
    "camila cabello", "khalid", "lauv", "bazzi", "troye sivan", "conan gray",
    "tom odell", "james arthur", "calum scott", "john legend", "alicia keys",
    "usher", "chris brown", "ne-yo", "neyo", "justin timberlake", "michael jackson",
    "whitney houston", "mariah carey", "celine dion", "elton john", "george michael",
    "backstreet boys", "westlife", "boyz ii men", "one direction", "bts", "blackpink",
    "jung kook", "jungkook", "sevdaliza", "mike posner", "avicii", "calvin harris",
    "david guetta", "marshmello", "alan walker", "kygo", "the chainsmokers", "zedd",
    "martin garrix", "tiesto", "shakira", "enrique iglesias", "ricky martin",
    "tyla", "ayra starr", "rema", "wizkid", "davido", "omah lay", "ckay",
    "joeboy", "fireboy dml", "asake", "victony", "ruger", "libianca", "burna boy",
    "tems", "kizz daniel", "adekunle gold", "oxlade", "simi", "tiwa savage",
    "p-square", "psquare", "tekno", "mr eazi", "diamond platnumz", "harmonize",
    "rayvanny", "zuchu", "sauti sol", "bien", "fally ipupa", "dadju", "aya nakamura",
    "stromae", "indila", "gims", "maitre gims", "clean bandit", "ellie goulding",
    "anne-marie", "rita ora", "jessie j", "demi lovato", "jonas brothers",
    "charli xcx", "bebe rexha", "ava max", "meghan trainor", "jason derulo",
    "zayn", "liam payne", "niall horan", "louis tomlinson", "john mayer",
    "jason mraz", "bruno major", "daniel caesar", "frank ocean", "giveon",
    "summer walker", "h.e.r.", "kehlani", "jhene aiko", "bryson tiller", "partynextdoor",
    "brent faiyaz", "miguel", "trey songz", "jeremih", "omarion", "mario",
    "ciara", "ashanti", "brandy", "monica", "aaliyah", "destiny's child", "tlc",
    "pink", "p!nk", "kelly clarkson", "avril lavigne", "britney spears",
    "christina aguilera", "jennifer lopez", "madonna", "janet jackson", "prince",
    "lionel richie", "stevie wonder", "phil collins", "bryan adams", "richard marx",
    "robbie williams", "james blunt", "passenger", "vance joy", "dean lewis",
    "jp saxe", "alec benjamin", "duncan laurence", "stephen sanchez", "jvke",
    "d4vd", "david kushner", "lolas", "lola young", "raye", "pinkpantheress",
    "beabadoobee", "clairo", "laufey", "mitski", "billie", "edward maya",
    "major lazer", "dj snake", "clean bandit", "rudimental", "disclosure",
    "calvin", "galantis", "alesso", "illenium", "kygo", "robin schulz",
    "lost frequencies", "felix jaehn", "sigala", "joel corry", "meduza",
    "maroon5", "linkin park", # Linkin Park -> other (rock)
]
if "linkin park" in POP_ARTISTS:
    POP_ARTISTS.remove("linkin park")

OTHER_EXPLICIT_ARTISTS = [
    # Reggae / Roots / Dancehall / Dub (huge collection in user's SSD!)
    "bob marley", "the wailers", "burning spear", "bunny wailer", "peter tosh",
    "gregory isaacs", "dennis brown", "buju banton", "cocoa tea", "cocoa t",
    "eric donaldson", "lucky dube", "steel pulse", "morgan heritage", "chronixx",
    "protoje", "koffee", "damian marley", "stephen marley", "ziggy marley",
    "sizzla", "capleton", "beenie man", "vybz kartel", "popcaan", "sean paul",
    "shaggy", "shenseea", "alkaline", "bounty killer", "busy signal",
    "tarrus riley", "romain virgo", "beres hammond", "barrington levy", "ub40",
    "culture", "israel vibration", "black uhuru", "third world", "inner circle",
    "aswad", "max romeo", "lee scratch perry", "king tubby", "jimmy cliff",
    "toots and the maytals", "desmond dekker", "alton ellis", "ken boothe",
    "john holt", "freddie mcgregor", "luciano", "richie spice", "jah cure",
    "gyptian", "konshens", "aidonia", "mavado", "masicka", "skillibeng",
    "dexta daps", "spice", "kranium", "stefflon don", "collie buddz", "rebelution",
    "stick figure", "slightly stoopid", "matisyahu", "gentleman", "alborosie",
    "kabaka pyramid", "jesse royal", "lila ike", "mortimer", "riddim",
    # Rock / Metal / Classic Rock / Soundtrack
    "linkin park", "nirvana", "metallica", "ac/dc", "guns n roses", "queen",
    "pink floyd", "led zeppelin", "the beatles", "rolling stones", "u2",
    "green day", "foo fighters", "red hot chili peppers", "arctic monkeys",
    "radiohead", "oasis", "bon jovi", "aerosmith", "eagles", "fleetwood mac",
    "creedence clearwater", "dire straits", "scorpions", "evanescence",
    "three days grace", "nickelback", "creed", "3 doors down", "paramore",
    "fall out boy", "panic! at the disco", "twenty one pilots", "my chemical romance",
    "system of a down", "slipknot", "disturbed", "breaking benjamin", "skillet",
    "hans zimmer", "ludovico einaudi", "mozart", "beethoven", "bach", "chopin",
    "yiruma", "kenny g", "miles davis", "john coltrane", "louis armstrong",
    "frank sinatra", "nat king cole", "bb king", "muddy waters", "ray charles",
    "bob dylan", "bruce springsteen", "pink floyd",
]

OTHER_FOLDER_KEYWORDS = [
    "burning spear", "bunny wailer", "bob marley", "eric  donaldson", "eric donaldson",
    "buju banton", "cocoa t", "riddim", "90s raggga", "ragga", "concious", "conscious",
    "reggae", "dub", "rock", "soundtrack", "classical", "jazz",
]


def _compile_phrase_regex(phrases: list[str]) -> re.Pattern:
    parts = []
    for p in sorted(set(phrases), key=len, reverse=True):
        if not p:
            continue
        esc = re.escape(p)
        if len(p) <= 3:
            parts.append(rf"\b{esc}\b")
        else:
            parts.append(rf"(?:^|[^a-z0-9]){esc}(?:$|[^a-z0-9])")
    return re.compile("|".join(parts), re.IGNORECASE)


_RE_GOSPEL_ARTIST = _compile_phrase_regex(GOSPEL_ARTISTS)
_RE_GOSPEL_TITLE = _compile_phrase_regex(GOSPEL_TITLE_KEYWORDS)
_RE_TRAD_ZIM = _compile_phrase_regex(TRAD_ZIM_ARTISTS)
_RE_TRAD_ZIM_KW = _compile_phrase_regex(["sungura", "chimurenga", "zimdancehall", "mbira", "museve"])
_RE_AMAPIANO = _compile_phrase_regex(AMAPIANO_ARTISTS)
_RE_AMAPIANO_KW = _compile_phrase_regex(["amapiano", "tshwala bam", "mnike", "amanikiniki", "adiwele"])
_RE_COUNTRY = _compile_phrase_regex(COUNTRY_ARTISTS)
_RE_TRAP = _compile_phrase_regex(TRAP_ARTISTS)
_RE_HIPHOP = _compile_phrase_regex(HIPHOP_ARTISTS)
_RE_OTHER = _compile_phrase_regex(OTHER_EXPLICIT_ARTISTS)
_RE_POP = _compile_phrase_regex(POP_ARTISTS)


def clean_query_text(s: str) -> str:
    s = (s or "").replace("\ufeff", "").replace("\u200b", "")
    s = re.sub(r"\.(mp3|m4a|opus|aac|wav|flac|ogg|wma|webm)$", "", s, flags=re.IGNORECASE)
    s = re.sub(r"\((?:MP3|M4A|OPUS|AAC)_\d+K\)", "", s, flags=re.IGNORECASE)
    s = re.sub(r"[\(\[\{][^)\]\}]*(official|video|audio|lyric|visual|hd|hq|4k|mv|remaster|explicit|clean|prod\.|feat|ft\.|songslover|fakaza|tubidy)[^)\]\}]*[\)\]\}]", " ", s, flags=re.IGNORECASE)
    s = re.sub(r"\b(official|video|audio|lyrics?|visualizer|hd|hq|mv|remastered|songslover|fakaza|tubidy|www\.[a-z0-9.-]+)\b", " ", s, flags=re.IGNORECASE)
    s = re.sub(r"^\s*\d{1,3}\s*[-._)\]]+\s*", "", s)
    s = s.replace("_", " ")
    s = re.sub(r"\s+", " ", s).strip(" -_.")
    return s


def layer1_curated_classify(artist: str, title: str, album: str, filepath: str) -> str | None:
    a = clean_query_text(artist).lower()
    t = clean_query_text(title).lower()
    al = clean_query_text(album).lower()
    fp = (filepath or "").lower()
    combined = f"{a} {t} {al}"
    noisy_artist = a in ("", "local music", "unknown", "artist", "various artists") or any(
        w in a for w in ("y2mate", "mp3lio", "mp3evo", "easy-j", "rockers mix", "8d tunes", "just 8d", "latinhype", "abuti wadi", "bopedi", "songslover", "fakaza", "tubidy")
    )
    a_or_t = combined if noisy_artist else a

    # 1. Explicit Reggae / Riddim / Roots album folders on SSD -> other
    if any(fk in fp for fk in OTHER_FOLDER_KEYWORDS):
        return "other"

    # 2. Gospel first (beats Zim artists who are gospel like Charamba / Zimpraise / Dorcas Moyo)
    if _RE_GOSPEL_ARTIST.search(a_or_t) or _RE_GOSPEL_ARTIST.search(al) or _RE_GOSPEL_TITLE.search(t):
        return "gospel"

    # 3. Traditional Zimbabwe (Sungura, Chimurenga, Zimdancehall, Zim Icons)
    if _RE_TRAD_ZIM.search(a_or_t) or _RE_TRAD_ZIM_KW.search(combined):
        return "traditional zimbabwe"

    # 4. Amapiano
    if _RE_AMAPIANO.search(a_or_t) or _RE_AMAPIANO_KW.search(t):
        return "amapiano"

    # 5. Country
    if _RE_COUNTRY.search(a_or_t):
        return "country"

    # 6. Trap (checked before general Hip-Hop)
    if _RE_TRAP.search(a_or_t) or re.search(r"\b(drill|trap)\b", t):
        return "trap"

    # 7. Hip-Hop
    if _RE_HIPHOP.search(a_or_t):
        return "hiphop"

    # 8. Explicit Other (Reggae, Rock, Classical, Jazz)
    if _RE_OTHER.search(a_or_t):
        return "other"

    # 9. Pop
    if _RE_POP.search(a_or_t):
        return "pop"

    return None


def map_genre_string(genre_raw: str, artist: str = "", title: str = "") -> str | None:
    g = (genre_raw or "").strip().lower()
    if not g or g in ("music", "unknown", "none", "other", "misc", "general", "audio", "podcast", "12", "255"):
        return None

    if any(k in g for k in ("gospel", "christian", "worship", "praise", "ccm", "inspirational", "hymn", "religious", "spiritual")):
        return "gospel"
    if any(k in g for k in ("amapiano", "gqom", "kwaito")):
        return "amapiano"
    if any(k in g for k in ("zimbabwe", "sungura", "chimurenga", "zimdancehall", "mbira")):
        return "traditional zimbabwe"
    if any(k in g for k in ("country", "honky", "bluegrass", "americana", "outlaw country", "nashville")):
        return "country"
    if any(k in g for k in ("trap", "drill", "dirty south", "southern rap", "atlanta rap", "rage")):
        return "trap"
    if any(k in g for k in ("hip-hop", "hip hop", "hiphop", "rap", "grime", "gangsta", "boom bap")):
        if _RE_TRAP.search(f"{artist} {title}".lower()):
            return "trap"
        return "hiphop"
    if any(k in g for k in ("pop", "r&b", "rnb", "soul", "dance", "electronic", "edm", "house", "synth", "singer/songwriter", "singer-songwriter", "indie", "alternative", "afrobeat", "afro-pop", "afropop", "afro pop", "latin", "disco", "funk", "k-pop", "vocal", "ballad", "contemporary")):
        return "pop"
    if any(k in g for k in ("reggae", "roots", "dancehall", "dub", "ska", "ragga", "rock", "metal", "punk", "jazz", "blues", "classical", "soundtrack", "score", "folk", "instrumental", "spoken", "comedy", "world", "african")):
        return "other"
    return None


_tls = threading.local()
def _get_session() -> requests.Session:
    s = getattr(_tls, "sess", None)
    if s is None:
        s = requests.Session()
        s.headers.update({"User-Agent": "MSpotLibraryClassifier/2.0"})
        adapter = requests.adapters.HTTPAdapter(pool_connections=10, pool_maxsize=10)
        s.mount("https://", adapter)
        _tls.sess = s
    return s


def query_itunes(query: str) -> str | None:
    try:
        r = _get_session().get(
            "https://itunes.apple.com/search",
            params={"term": query, "media": "music", "entity": "song", "limit": 3},
            timeout=3.5,
        )
        if r.status_code == 200:
            results = (r.json() or {}).get("results") or []
            for item in results:
                g = (item.get("primaryGenreName") or "").strip()
                if g:
                    return g
    except Exception:
        return None
    return None


def query_deezer(query: str) -> str | None:
    try:
        sess = _get_session()
        r = sess.get("https://api.deezer.com/search", params={"q": query, "limit": 2}, timeout=3.5)
        if r.status_code != 200:
            return None
        items = (r.json() or {}).get("data") or []
        if not items:
            return None
        album_id = (items[0].get("album") or {}).get("id")
        if album_id:
            r2 = sess.get(f"https://api.deezer.com/album/{album_id}", timeout=3.5)
            if r2.status_code == 200:
                genres = ((r2.json() or {}).get("genres") or {}).get("data") or []
                if genres:
                    return (genres[0].get("name") or "").strip()
    except Exception:
        return None
    return None


def online_lookup_genre(query: str) -> str:
    """Query iTunes first (fastest, richest genre tags), fallback to Deezer if unmatched."""
    g = query_itunes(query)
    if g:
        return g
    g2 = query_deezer(query)
    return g2 or ""


def read_id3_genre(filepath: str) -> str:
    try:
        mf = MutagenFile(filepath, easy=True)
        if mf and mf.tags:
            v = mf.tags.get("genre")
            if isinstance(v, list) and v:
                return str(v[0]).strip()
            if v:
                return str(v).strip()
    except Exception:
        pass
    return ""


def main():
    con = sqlite3.connect(DB_PATH)
    con.row_factory = sqlite3.Row
    con.execute("PRAGMA busy_timeout = 15000")

    # 1. Ensure category column & index exist
    cols = {r["name"] for r in con.execute("PRAGMA table_info(music_tracks)")}
    if "category" not in cols:
        con.execute("ALTER TABLE music_tracks ADD COLUMN category TEXT NOT NULL DEFAULT 'other'")
    con.execute("CREATE INDEX IF NOT EXISTS idx_mspot_category ON music_tracks(category)")
    con.commit()

    rows = [dict(r) for r in con.execute("SELECT id, filepath, filename, title, artist, album, category FROM music_tracks")]
    print(f"Loaded {len(rows)} tracks for 8-category classification...")

    # Load persistent online lookup cache
    online_cache = {}
    if os.path.isfile(CACHE_PATH):
        try:
            with open(CACHE_PATH, "r", encoding="utf-8") as f:
                online_cache = json.load(f)
        except Exception:
            online_cache = {}

    assignments = {}
    layer_hits = Counter()
    pending_online = []  # list of (row, query_key)

    for r in rows:
        cat = layer1_curated_classify(r["artist"], r["title"], r["album"] or "", r["filepath"])
        if cat:
            assignments[r["id"]] = cat
            layer_hits["layer1_curated"] += 1
            continue

        # Prepare clean search query for online lookup
        ca = clean_query_text(r["artist"])
        ct = clean_query_text(r["title"])
        if ca.lower() in ("local music", "unknown", "artist", "various artists", ""):
            q = ct
        else:
            q = f"{ca} {ct}".strip()
        q = re.sub(r"\s+", " ", q).strip()[:90]
        if len(q) < 3 or re.fullmatch(r"(?:track|audio)\s*\d+", q.lower()):
            # Generic untitled file — check ID3 genre directly
            id3g = read_id3_genre(r["filepath"])
            mapped = map_genre_string(id3g, r["artist"], r["title"])
            assignments[r["id"]] = mapped or "other"
            layer_hits["layer3_id3" if mapped else "layer4_other"] += 1
        else:
            pending_online.append((r, q.lower(), q))

    unique_queries = {}
    for _, qk, qraw in pending_online:
        if qk not in online_cache and qk not in unique_queries:
            unique_queries[qk] = qraw

    print(f"Layer 1 curated classified: {layer_hits['layer1_curated']} tracks | Remaining for online lookup: {len(pending_online)} tracks ({len(unique_queries)} unique uncached queries, {len(online_cache)} cached)", flush=True)

    # Layer 2: Fast keep-alive pooled parallel online lookup (8 workers, IPv4, periodic flush)
    if unique_queries:
        items_list = list(unique_queries.items())
        completed = 0
        start_t = time.time()

        def worker(pair):
            qk, qraw = pair
            g = online_lookup_genre(qraw)
            time.sleep(0.05)
            return qk, g

        with concurrent.futures.ThreadPoolExecutor(max_workers=8) as ex:
            for qk, genre_str in ex.map(worker, items_list):
                online_cache[qk] = genre_str
                completed += 1
                if completed % 60 == 0 or completed == len(items_list):
                    elapsed = time.time() - start_t
                    print(f"  Online lookup progress: {completed}/{len(items_list)} ({elapsed:.1f}s)", flush=True)
                    try:
                        with open(CACHE_PATH, "w", encoding="utf-8") as cf:
                            json.dump(online_cache, cf, indent=1, ensure_ascii=False)
                    except Exception:
                        pass

        with open(CACHE_PATH, "w", encoding="utf-8") as cf:
            json.dump(online_cache, cf, indent=1, ensure_ascii=False)

    # Apply Layer 2 -> Layer 3 (ID3 tag) -> Layer 4 ('other')
    for r, qk, _ in pending_online:
        raw_online = online_cache.get(qk, "")
        mapped = map_genre_string(raw_online, r["artist"], r["title"])
        if mapped:
            assignments[r["id"]] = mapped
            layer_hits["layer2_online"] += 1
            continue

        id3g = read_id3_genre(r["filepath"])
        mapped_id3 = map_genre_string(id3g, r["artist"], r["title"])
        if mapped_id3:
            assignments[r["id"]] = mapped_id3
            layer_hits["layer3_id3"] += 1
            continue

        assignments[r["id"]] = "other"
        layer_hits["layer4_other"] += 1

    # Write all categories to SQLite atomically + bump updated_at so mobile delta sync catches every track!
    now_iso = time.strftime("%Y-%m-%dT%H:%M:%S+02:00")
    cur = con.cursor()
    cur.execute("BEGIN IMMEDIATE")
    try:
        for tid, cat in assignments.items():
            assert cat in VALID_CATEGORIES, f"Invalid category {cat}"
            cur.execute("UPDATE music_tracks SET category = ?, updated_at = ? WHERE id = ?", (cat, now_iso, tid))
        cur.execute("""
            INSERT INTO mspot_meta (key, val) VALUES ('sanitizer_version', '3')
            ON CONFLICT(key) DO UPDATE SET val = excluded.val
        """)
        con.commit()
    except Exception:
        con.rollback()
        raise

    # Print final distribution & verify 100% coverage
    dist = con.execute("SELECT category, COUNT(*) c FROM music_tracks GROUP BY category ORDER BY c DESC").fetchall()
    nulls = con.execute("SELECT COUNT(*) FROM music_tracks WHERE category IS NULL OR category NOT IN ('pop','hiphop','trap','gospel','amapiano','country','traditional zimbabwe','other')").fetchone()[0]
    ic = con.execute("PRAGMA integrity_check").fetchone()[0]
    con.execute("PRAGMA wal_checkpoint(TRUNCATE)")
    con.close()

    for suf in ("", "-wal", "-shm"):
        p = DB_PATH + suf
        if os.path.exists(p):
            try:
                os.chmod(p, 0o666)
            except OSError:
                pass
    try:
        os.chmod(CACHE_PATH, 0o666)
    except OSError:
        pass

    print("\n=== CATEGORIZATION COMPLETE ===")
    print("Layer hits:", dict(layer_hits))
    print("Category distribution (100% coverage):")
    for row in dist:
        print(f"  {row['category']:22s}: {row['c']:5d}")
    print(f"Invalid/NULL categories: {nulls} | PRAGMA integrity_check: {ic}")


if __name__ == "__main__":
    main()
