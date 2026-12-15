"""HTTP/3 (QUIC) smoke check: python h3-check.py HOST PORT PATH -> exits non-zero on failure."""
import asyncio, ssl, sys
from aioquic.asyncio import connect
from aioquic.asyncio.protocol import QuicConnectionProtocol
from aioquic.h3.connection import H3_ALPN, H3Connection
from aioquic.h3.events import HeadersReceived, DataReceived
from aioquic.quic.configuration import QuicConfiguration
class C(QuicConnectionProtocol):
    def __init__(s,*a,**k):
        super().__init__(*a,**k); s.h3=H3Connection(s._quic); s.done=asyncio.Event(); s.out=[]
    def quic_event_received(s,ev):
        for e in s.h3.handle_event(ev):
            if isinstance(e,HeadersReceived): s.out.append(dict((k.decode(),v.decode()) for k,v in e.headers))
            if isinstance(e,DataReceived):
                s.out.append(e.data)
                if e.stream_ended: s.done.set()
async def main(host, port, path):
    cfg=QuicConfiguration(is_client=True, alpn_protocols=H3_ALPN, verify_mode=ssl.CERT_NONE, server_name="localhost")
    async with connect(host, port,configuration=cfg,create_protocol=C) as c:
        sid=c._quic.get_next_available_stream_id()
        c.h3.send_headers(sid,[(b":method",b"GET"),(b":scheme",b"https"),(b":authority",b"localhost"),(b":path",path.encode())],end_stream=True)
        c.transmit(); await asyncio.wait_for(c.done.wait(),5)
        status = c.out[0].get(":status") if c.out else None
        print("HTTP/3 response:", c.out)
        if status != "200":
            sys.exit(f"expected 200 over HTTP/3, got {status}")
        print("HTTP/3 OK")
asyncio.run(main(sys.argv[1], int(sys.argv[2]), sys.argv[3]))
