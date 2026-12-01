#include <WiFi.h>
#include <HTTPClient.h>
#include <DHT11.h> // Library "DHT11" oleh Dhruba Saha (versi 2.x)

const char *WIFI_SSID = "Tenggeng";
const char *WIFI_PASSWORD = "ganteng12";
const char *API_URL = "http://10.19.84.250/lock-only/service/ingest_sensor.php";
const char *API_KEY = "Giutvb39xs3dungdaqzolp739ng765des";
const char *ROOM_ID = "RM001";

const uint8_t DHT_PIN = 10;
const uint8_t LDR_PIN = A0;
const uint32_t SEND_INTERVAL_MS = 10000;
const uint32_t WIFI_TIMEOUT_MS = 20000;
const uint32_t WIFI_RETRY_MS = 5000;
const uint8_t DHT_MAX_TRY = 6;

DHT11 dht11(DHT_PIN);

uint32_t lastSendAt = 0;
uint32_t lastReconnectAt = 0;

// Alasan putus dari ESP32 (202 = auth gagal/password, 201 = SSID tidak ditemukan,
// 15 = handshake timeout, 205 = koneksi gagal, 2 = auth expire).
void onWiFiEvent(arduino_event_id_t event, arduino_event_info_t info)
{
    if (event == ARDUINO_EVENT_WIFI_STA_DISCONNECTED)
    {
        Serial.printf("\n[WiFi] Putus, alasan: %d\n", info.wifi_sta_disconnected.reason);
    }
}

// Diagnosis: tampilkan semua jaringan 2.4 GHz yang terlihat oleh ESP32.
void scanWiFi()
{
    Serial.println("Memindai jaringan Wi-Fi 2.4 GHz...");
    int n = WiFi.scanNetworks();
    if (n <= 0)
    {
        Serial.println("Tidak ada jaringan terdeteksi.");
        return;
    }
    for (int i = 0; i < n; i++)
    {
        Serial.printf("%2d. \"%s\"  RSSI %d dBm  ch %d%s\n",
                      i + 1, WiFi.SSID(i).c_str(), WiFi.RSSI(i), WiFi.channel(i),
                      WiFi.SSID(i) == WIFI_SSID ? "  <-- SSID target" : "");
    }
    WiFi.scanDelete();
}

// Tunggu Wi-Fi terhubung; kembalikan false jika melewati batas waktu.
bool waitForWiFi(uint32_t timeoutMs)
{
    uint32_t start = millis();
    while (WiFi.status() != WL_CONNECTED)
    {
        if (millis() - start >= timeoutMs)
        {
            return false;
        }
        delay(500);
        Serial.print(".");
    }
    return true;
}

void connectWiFi()
{
    WiFi.onEvent(onWiFiEvent);
    WiFi.mode(WIFI_STA);
    WiFi.setAutoReconnect(true);
    // Matikan modem sleep agar interupsi Wi-Fi lebih jarang mengganggu
    // pembacaan DHT11 yang sensitif terhadap waktu.
    WiFi.setSleep(false);
    // Alasan putus 2 (auth expire) sering terjadi di board ESP32-C3 Super Mini
    // karena daya pemancar terlalu tinggi; turunkan daya agar autentikasi berhasil.
    WiFi.setTxPower(WIFI_POWER_8_5dBm);
    scanWiFi();
    WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

    Serial.print("Menghubungkan Wi-Fi");
    if (!waitForWiFi(WIFI_TIMEOUT_MS))
    {
        Serial.println();
        // 1 = SSID tidak ditemukan, 4 = gagal konek (password salah), 6 = terputus
        Serial.printf("Status Wi-Fi: %d\n", (int)WiFi.status());
        Serial.println("Wi-Fi gagal terhubung, restart...");
        delay(1000);
        ESP.restart();
    }

    Serial.println();
    Serial.print("IP ESP32: ");
    Serial.println(WiFi.localIP());
    Serial.print("Gateway : ");
    Serial.println(WiFi.gatewayIP());
    Serial.printf("RSSI    : %d dBm\n", WiFi.RSSI());
}

// DHT11 butuh jeda >= 1 detik antar pembacaan, jadi dicoba ulang dengan jeda.
bool readDHT(float &temperature, float &humidity)
{
    for (uint8_t i = 0; i < DHT_MAX_TRY; i++)
    {
        int t = 0, h = 0;
        int result = dht11.readTemperatureHumidity(t, h);

        if (result == 0)
        {
            temperature = (float)t;
            humidity = (float)h;
            return true;
        }

        Serial.println(DHT11::getErrorString(result));
        delay(2000);
    }
    return false;
}

void sendSensorData()
{
    float humidity, temperature;

    if (!readDHT(temperature, humidity))
    {
        Serial.println("Gagal membaca sensor DHT.");
        return;
    }

    int brightness = map(analogRead(LDR_PIN), 0, 4095, 0, 1023);
    brightness = constrain(brightness, 0, 1023);

    char body[128];
    snprintf(body, sizeof(body),
             "{\"id_ruang\":\"%s\",\"suhu\":%.2f,\"kelembapan\":%.2f,\"kecerahan\":%d}",
             ROOM_ID, temperature, humidity, brightness);

    Serial.print("Kirim: ");
    Serial.println(body);

    HTTPClient http;
    http.setConnectTimeout(5000);
    http.setTimeout(5000);

    if (!http.begin(API_URL))
    {
        Serial.println("URL API tidak valid.");
        return;
    }

    http.addHeader("Content-Type", "application/json");
    http.addHeader("X-API-Key", API_KEY);

    int responseCode = http.POST(body);
    Serial.print("HTTP ");
    Serial.println(responseCode);

    if (responseCode > 0)
    {
        Serial.println(http.getString());
        if (responseCode < 200 || responseCode >= 300)
        {
            Serial.println("Server menolak data (cek API key / id_ruang).");
        }
    }
    else
    {
        Serial.println(http.errorToString(responseCode));
        Serial.println("Server tidak terjangkau (cek IP server, firewall, Apache).");
    }

    http.end();
}

void setup()
{
    Serial.begin(115200);
    analogReadResolution(12);

    if (strcmp(API_KEY, "GANTI_DENGAN_ESP32_API_KEY") == 0)
    {
        Serial.println("PERINGATAN: API_KEY masih nilai bawaan, ganti dulu!");
    }

    connectWiFi();

    // Kirim pertama langsung setelah DHT sempat stabil, tanpa cek lastSendAt == 0.
    delay(2000);
    lastSendAt = millis() - SEND_INTERVAL_MS;
}

void loop()
{
    if (WiFi.status() != WL_CONNECTED)
    {
        if (millis() - lastReconnectAt >= WIFI_RETRY_MS)
        {
            lastReconnectAt = millis();
            Serial.println("Wi-Fi terputus, mencoba menyambung ulang...");
            WiFi.disconnect();
            WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
        }
        delay(200);
        return;
    }

    if (millis() - lastSendAt >= SEND_INTERVAL_MS)
    {
        lastSendAt = millis();
        sendSensorData();
    }
}
