@echo off
chcp 65001 >nul
cd /d "%~dp0"
title Alinhavo - ambiente de teste
echo.
echo  == Alinhavo: subindo o ambiente de teste no Docker ==
echo.
docker info >nul 2>&1
if errorlevel 1 (
  echo  O Docker Desktop nao esta rodando. Abra o Docker Desktop, espere ficar verde e rode este arquivo de novo.
  pause
  exit /b 1
)

echo  [1/3] Montando e ligando os containers (a primeira vez demora alguns minutos)...
docker compose -f docker-compose.teste.yml up -d --build
if errorlevel 1 (
  echo.
  echo  Nao foi possivel subir. Copie as mensagens acima e mande para o Claude.
  pause
  exit /b 1
)

echo.
echo  [2/3] Esperando o sistema ficar pronto...
set /a tentativas=0
:espera
set /a tentativas+=1
if %tentativas% gtr 60 (
  echo  O sistema nao ficou pronto em 3 minutos. Veja: docker compose -f docker-compose.teste.yml logs app
  pause
  exit /b 1
)
timeout /t 3 /nobreak >nul
for /f %%s in ('docker inspect --format "{{.State.Health.Status}}" alinhavo-teste-app-1 2^>nul') do set saude=%%s
if not "%saude%"=="healthy" goto espera

echo.
echo  [3/3] Conferindo os dados de exemplo...
for /f %%n in ('docker compose -f docker-compose.teste.yml exec -T postgres psql -U alinhavo -d alinhavo -tAc "select count(*) from lojas"') do set lojas=%%n
if "%lojas%"=="0" (
  docker compose -f docker-compose.teste.yml exec -T app php artisan db:seed --force
) else (
  echo  Os dados de exemplo ja estavam la.
)

echo.
echo  ================================================================
echo   Pronto!  http://localhost:8000
echo.
echo   Administrador:  admin@mdiniz.test    senha: senha123
echo   Vendedora:      juliana@mdiniz.test  senha: senha123
echo   Outra loja:     admin@exemplo.test   senha: senha123
echo   Site da loja:   http://m-diniz-multimarcas.localhost:8000
echo   Plataforma:     plataforma@alinhavo.test  senha: senha123  (em http://localhost:8000/plataforma)
echo.
echo   SEFAZ simulada: em Notas de entrada, leia a chave
echo   52261211222333000181550010000005671000567891
echo.
echo   Para desligar: docker compose -f docker-compose.teste.yml down
echo  ================================================================
start "" http://localhost:8000
echo.
pause
