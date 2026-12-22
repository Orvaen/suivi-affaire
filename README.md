docker build -t suivi-affaire .
docker run -d --name suivi-affaire -p 8090:80 suivi-affaire