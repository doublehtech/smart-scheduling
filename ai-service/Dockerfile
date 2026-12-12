# Dịch vụ AI: không trạng thái, chỉ nhận từ backend qua mạng nội bộ + X-Service-Key.
FROM python:3.12-slim
WORKDIR /srv
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY app ./app
ENV PYTHONUNBUFFERED=1 AI_HOST=0.0.0.0 AI_PORT=8003
EXPOSE 8003
CMD ["python", "-m", "app.main"]
