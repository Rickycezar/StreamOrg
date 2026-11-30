"""
StreamOrg's voice: reads short texts aloud with Piper and answers WAV audio.

Deployed as its own Coolify app from this folder (base directory /tts),
reachable only by the StreamOrg app on the internal network. Every request
but /health needs the shared token (TTS_TOKEN) as a Bearer token.

    GET  /health   {"ok": true, "voices": [...]} (no token needed)
    POST /speak    {"text": "...", "voice": "pt_BR-faber-medium", "rate": 1.0}
                   -> audio/wav, or a JSON error

Voices are the Piper models in VOICES_DIR (<name>.onnx with its
<name>.onnx.json), loaded on first use and kept in memory.
"""

import hmac
import io
import json
import os
import re
import threading
import wave
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

from piper import PiperVoice, SynthesisConfig

VOICES_DIR = os.environ.get('VOICES_DIR', '/voices')
TOKEN = os.environ.get('TTS_TOKEN', '')
PORT = int(os.environ.get('PORT', '8080'))
MAX_TEXT = 600
NAME = re.compile(r'^[a-z]{2}_[A-Z]{2}-[a-z0-9_]+-(x_low|low|medium|high)$')

loaded = {}
loading = threading.Lock()


def available():
    """The voices on disk, by name."""
    return sorted(f[:-5] for f in os.listdir(VOICES_DIR) if f.endswith('.onnx') and os.path.exists(os.path.join(VOICES_DIR, f + '.json')))


def voice(name):
    """A voice by name, loaded once; None when there is no such voice."""
    if not NAME.match(name) or name not in available():
        return None
    with loading:
        if name not in loaded:
            loaded[name] = PiperVoice.load(os.path.join(VOICES_DIR, name + '.onnx'))
        return loaded[name]


def speak(model, text, rate):
    """The text read aloud by the model, as WAV bytes."""
    out = io.BytesIO()
    with wave.open(out, 'wb') as wav:
        model.synthesize_wav(text, wav, syn_config=SynthesisConfig(length_scale=1.0 / rate))
    return out.getvalue()


class Handler(BaseHTTPRequestHandler):
    """The two routes; anything else is a 404."""

    server_version = 'StreamOrgVoice'

    def log_message(self, format, *args):
        pass

    def answer(self, status, body, kind='application/json'):
        data = json.dumps(body).encode() if kind == 'application/json' else body
        self.send_response(status)
        self.send_header('Content-Type', kind)
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def do_GET(self):
        if self.path == '/health':
            self.answer(200, {'ok': True, 'voices': available()})
        else:
            self.answer(404, {'error': 'not found'})

    def do_POST(self):
        if self.path != '/speak':
            return self.answer(404, {'error': 'not found'})
        given = self.headers.get('Authorization', '')
        if not TOKEN or not hmac.compare_digest(given, 'Bearer ' + TOKEN):
            return self.answer(401, {'error': 'unauthorized'})
        try:
            size = int(self.headers.get('Content-Length', '0'))
            asked = json.loads(self.rfile.read(min(size, 8192)) or b'{}')
            text = ' '.join(str(asked.get('text', '')).split())[:MAX_TEXT]
            rate = min(2.0, max(0.5, float(asked.get('rate', 1.0))))
            name = str(asked.get('voice', ''))
        except (ValueError, TypeError):
            return self.answer(400, {'error': 'bad request'})
        if not text:
            return self.answer(400, {'error': 'no text'})
        model = voice(name)
        if model is None:
            return self.answer(404, {'error': 'no such voice'})
        self.answer(200, speak(model, text, rate), 'audio/wav')


if __name__ == '__main__':
    ThreadingHTTPServer(('0.0.0.0', PORT), Handler).serve_forever()
