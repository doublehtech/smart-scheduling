# Dịch vụ xếp lịch (FastAPI + OR-Tools)
FROM python:3.12-slim
WORKDIR /srv
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY main.py ./
COPY bo_may_xep_lich ./bo_may_xep_lich
ENV PYTHONUNBUFFERED=1
EXPOSE 8010
CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "8010"]
