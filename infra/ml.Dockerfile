# Service ML (FastAPI) : contexte RDC, embeddings, RAG. PyTorch CPU pour garder l'image raisonnable.
FROM python:3.11-slim
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 PIP_NO_CACHE_DIR=1 \
    HF_HOME=/models/huggingface SENTENCE_TRANSFORMERS_HOME=/models/huggingface
RUN apt-get update && apt-get install -y --no-install-recommends tesseract-ocr tesseract-ocr-fra ffmpeg curl \
 && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY requirements.txt /tmp/requirements.txt
RUN pip install torch --index-url https://download.pytorch.org/whl/cpu \
 && pip install -r /tmp/requirements.txt
EXPOSE 8000
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000"]
