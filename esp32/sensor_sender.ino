#include <WiFi.h>
#include <HTTPClient.h>
#include <DHT11.h>

const char *WIFI_SSID = "KOST PUTRA POJOK 5G";
const char *WIFI_PASSWORD = "12345678";
const char *API_URL = "http://192.168.1.32/lock-only/service/ingest_sensor.php";
const char *API_KEY = "GANTI_DENGAN_ESP32_API_KEY";
const char *ROOM_ID = "RM001";

const uint8_t DHT_PIN = 4;
const uint8_t LDR_PIN = 3;
const uint32_t SEND_INTERVAL_MS = 10000;

#define DHT_TYPE DHT11
DHT dht(DHT_PIN, DHT_TYPE);

uint32_t lastSendAt = 0;

void connectWiFi()
{
    WiFi.mode(WIFI_STA);
    WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

    Serial.print("Menghubungkan Wi-Fi");
    while (WiFi.status() != WL_CONNECTED)
    {
        delay(500);
        Serial.print(".");
    }

    Serial.println();
    Serial.print("IP ESP32: ");
    Serial.println(WiFi.localIP());
}

void sendSensorData()
{
    float humidity = dht.readHumidity();
    float temperature = dht.readTemperature();

    if (isnan(temperature) || isnan(humidity))
    {
        Serial.println("Gagal membaca sensor DHT.");
        return;
    }

    int brightness = map(analogRead(LDR_PIN), 0, 4095, 0, 1023);
    String body = "{\"id_ruang\":\"";
    body += ROOM_ID;
    body += "\",\"suhu\":";
    body += String(temperature, 2);
    body += ",\"kelembapan\":";
    body += String(humidity, 2);
    body += ",\"kecerahan\":";
    body += String(brightness);
    body += "}";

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
    }
    else
    {
        Serial.println(http.errorToString(responseCode));
    }

    http.end();
}

void setup()
{
    Serial.begin(115200);
    analogReadResolution(12);
    dht.begin();
    connectWiFi();
}

void loop()
{
    if (WiFi.status() != WL_CONNECTED)
    {
        WiFi.reconnect();
        delay(1000);
        return;
    }

    if (lastSendAt == 0 || millis() - lastSendAt >= SEND_INTERVAL_MS)
    {
        lastSendAt = millis();
        sendSensorData();
    }
}
