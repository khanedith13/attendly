# Attendly Docker Setup

## Requirements

- Docker Desktop, or Docker Engine with Docker Compose
- Git

## First-time setup

From the repository root:

```bash
cp backend/.env.example backend/.env
docker compose up --build -d