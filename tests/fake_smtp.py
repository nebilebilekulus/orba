# Tiny SMTP server for tests: python3 tests/fake_smtp.py PORT OUTFILE  (accepts AUTH LOGIN, appends each DATA body to OUTFILE)
import socketserver, sys
class H(socketserver.StreamRequestHandler):
    def w(self, s): self.wfile.write((s + "\r\n").encode())
    def handle(self):
        self.w("220 fake"); data = False; buf = []
        while True:
            line = self.rfile.readline()
            if not line: return
            l = line.decode().rstrip("\r\n")
            if data:
                if l == ".":
                    data = False; open(sys.argv[2], "a").write("\n".join(buf) + "\n=====\n"); buf = []; self.w("250 ok")
                else: buf.append(l)
                continue
            u = l.upper()
            if u.startswith("EHLO"): self.w("250-fake"); self.w("250 AUTH LOGIN")
            elif u == "AUTH LOGIN": self.w("334 VXNlcm5hbWU6")
            elif u.startswith("MAIL") or u.startswith("RCPT"): self.w("250 ok")
            elif u == "DATA": data = True; self.w("354 go")
            elif u == "QUIT": self.w("221 bye"); return
            else: self.w("334 UGFzc3dvcmQ6" if not hasattr(self, "u") and not setattr(self, "u", 1) else "235 ok")
socketserver.TCPServer.allow_reuse_address = True
socketserver.ThreadingTCPServer(("127.0.0.1", int(sys.argv[1])), H).serve_forever()
