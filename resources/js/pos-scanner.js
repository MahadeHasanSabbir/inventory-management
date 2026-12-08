/*
 * Camera barcode scanning for the till (App\Filament\App\Pages\PointOfSale),
 * loaded on that page only. Uses the rear camera when there is one.
 *
 *   window.posScanner.start(videoElement, code => ...)
 *   window.posScanner.stop()
 *   window.posScanner.feedback(ok)   beep and buzz after a scan
 */
import { BrowserMultiFormatReader } from '@zxing/browser';

// A code held in front of the camera is read many times a second: report it once.
const REPEAT_MS = 1500;

let reader = null;
let controls = null;
let last = { code: null, at: 0 };
let audio = null;

window.posScanner = {
    async start(video, onCode) {
        this.stop();
        reader ??= new BrowserMultiFormatReader();

        controls = await reader.decodeFromConstraints(
            { audio: false, video: { facingMode: { ideal: 'environment' } } },
            video,
            (result) => {
                if (!result) {
                    return;
                }

                const code = result.getText();
                const now = Date.now();

                if (code === last.code && now - last.at < REPEAT_MS) {
                    return;
                }

                last = { code, at: now };
                onCode(code);
            },
        );
    },

    stop() {
        controls?.stop();
        controls = null;
    },

    feedback(ok = true) {
        navigator.vibrate?.(ok ? 40 : [80, 60, 80]);

        try {
            audio ??= new AudioContext();
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();
            oscillator.frequency.value = ok ? 1200 : 300;
            gain.gain.value = 0.08;
            oscillator.connect(gain).connect(audio.destination);
            oscillator.start();
            oscillator.stop(audio.currentTime + (ok ? 0.08 : 0.25));
        } catch {
            // No sound available: the vibration (or nothing) will do.
        }
    },
};
