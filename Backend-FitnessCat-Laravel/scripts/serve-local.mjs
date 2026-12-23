// Solo desarrollo. npm run serve:local -- [puerto] [procesos]
import { spawn } from 'node:child_process';
import { createConnection, createServer } from 'node:net';
import { createInterface } from 'node:readline';
import { fileURLToPath } from 'node:url';

const host = '127.0.0.1';
const port = Number(process.argv[2] ?? 8010);
const count = Number(process.argv[3] ?? 3);
if (!Number.isInteger(port) || port < 1024 || port > 65535 ||
    !Number.isInteger(count) || count < 1 || count > 8) {
    console.error('Uso: npm run serve:local -- [puerto 1024-65535] [procesos 1-8]');
    process.exit(1);
}

const children = new Set();
const env = { ...process.env, XDEBUG_MODE: 'off' };
delete env.PHP_CLI_SERVER_WORKERS;
process.on('exit', () => {
    for (const child of children) child.kill();
});
for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP']) {
    process.on(signal, () => process.exit(0));
}

function fail(error) {
    console.error(error.message);
    process.exit(1);
}

function startWorker() {
    return new Promise((resolve) => {
        const child = spawn('php', [
            '-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1',
            '-d', 'opcache.validate_timestamps=1', '-d', 'opcache.revalidate_freq=0',
            '-S', host + ':0', fileURLToPath(new URL('../server.php', import.meta.url)),
        ], {
            cwd: new URL('../public/', import.meta.url),
            env,
            windowsHide: true,
            stdio: ['ignore', 'inherit', 'pipe'],
        });
        children.add(child);
        child.on('error', fail);
        child.on('exit', () => {
            children.delete(child);
            fail(new Error('Se cerró un proceso PHP. Se detiene el servidor local.'));
        });
        const timeout = setTimeout(() => fail(new Error('PHP no confirmó su puerto.')), 10000);
        const lines = createInterface({ input: child.stderr });
        lines.on('line', (line) => {
            const ready = line.match(/Development Server \(http:\/\/127\.0\.0\.1:(\d+)\) started/);
            if (!ready) {
                console.error(line);
                return;
            }
            clearTimeout(timeout);
            resolve({ port: Number(ready[1]), active: 0 });
        });
    });
}

// PHP cierra la conexión tras cada respuesta. El paso TCP conserva Host,
// cookies, cuerpos de formularios y descargas sin reinterpretar HTTP.
const workers = await Promise.all(Array.from({ length: count }, startWorker));
function forward(client) {
    const worker = workers.reduce((a, b) => a.active <= b.active ? a : b);
    worker.active++;
    const upstream = createConnection({ host, port: worker.port });
    upstream.on('close', () => {
        worker.active--;
        client.end();
    });
    client.on('close', () => upstream.destroy());
    client.on('error', () => upstream.destroy());
    upstream.on('error', () => client.destroy());
    client.pipe(upstream).pipe(client);
}

const server = createServer((client) => {
    // Las preconexiones del navegador no deben ocupar un proceso PHP.
    client.once('error', () => client.destroy());
    client.once('readable', () => {
        if (client.readableLength) forward(client);
        else client.end();
    });
});
server.on('error', fail);
server.listen(port, host, () => {
    console.log('FitnessCat en http://' + host + ':' + port + ' (' + count + ' procesos PHP). Ctrl+C para salir.');
});
