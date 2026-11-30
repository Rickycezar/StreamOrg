# StreamOrg's voice (Piper). Deployed as its own Coolify app from this
# folder (base directory /tts), next to the PHP app, with no public port:
# the app reaches it on the internal network (TTS_URL) with the shared
# token (TTS_TOKEN). The voices in voices.txt are downloaded at build time.
FROM python:3.12-slim

ENV PYTHONUNBUFFERED=1 VOICES_DIR=/voices PORT=8080
WORKDIR /app

RUN pip install --no-cache-dir piper-tts==1.8.0

COPY voices.txt ./
RUN mkdir -p /voices && python - <<'PY'
import urllib.request
base = 'https://huggingface.co/rhasspy/piper-voices/resolve/main/'
for name in open('voices.txt').read().split():
    lang, speaker, quality = name.split('-')
    path = f"{lang.split('_')[0]}/{lang}/{speaker}/{quality}/{name}"
    for ext in ('.onnx', '.onnx.json'):
        urllib.request.urlretrieve(base + path + ext, f'/voices/{name}{ext}')
PY

COPY server.py ./

RUN useradd --system --no-create-home --user-group streamorg-voice
USER streamorg-voice
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD python -c "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8080/health', timeout=4)" || exit 1

CMD ["python", "server.py"]
