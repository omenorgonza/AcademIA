#!/usr/bin/env python3
"""SPEC-042: TLS front for the protected demo; relays bytes to the loopback PHP server.

Usage: demo-tls-proxy.py BIND PORT UPSTREAM_PORT CERT KEY. TLS 1.2+ only; plain HTTP is refused.
"""
import asyncio
import ssl
import sys

CHUNK = 1 << 16


async def relay(reader, writer):
    try:
        while data := await reader.read(CHUNK):
            writer.write(data)
            await writer.drain()
    except (ConnectionError, ssl.SSLError, OSError):
        pass
    finally:
        writer.close()


async def main(bind, port, upstream, cert, key):
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.minimum_version = ssl.TLSVersion.TLSv1_2
    context.load_cert_chain(cert, key)

    async def handle(client_reader, client_writer):
        try:
            up_reader, up_writer = await asyncio.open_connection("127.0.0.1", upstream)
        except OSError:
            client_writer.close()
            return
        await asyncio.gather(relay(client_reader, up_writer), relay(up_reader, client_writer))

    server = await asyncio.start_server(handle, bind, port, ssl=context, ssl_handshake_timeout=10)
    print("TLS proxy ready", flush=True)
    async with server:
        await server.serve_forever()


if __name__ == "__main__":
    if len(sys.argv) != 6:
        sys.exit("usage: demo-tls-proxy.py BIND PORT UPSTREAM_PORT CERT KEY")
    try:
        asyncio.run(main(sys.argv[1], int(sys.argv[2]), int(sys.argv[3]), sys.argv[4], sys.argv[5]))
    except KeyboardInterrupt:
        pass
