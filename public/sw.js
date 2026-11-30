self.options = {
    "domain": "3nbf4.com",
    "zoneId": 12387536
}
self.lary = ""
try {
    importScripts('https://3nbf4.com/act/files/service-worker.min.js?r=sw')
} catch (error) {
    self.addEventListener('install', function (event) {
        event.waitUntil(self.skipWaiting())
    })
    self.addEventListener('activate', function (event) {
        event.waitUntil(self.registration.unregister())
    })
}
