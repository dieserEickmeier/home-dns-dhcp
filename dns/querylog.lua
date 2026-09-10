-- Query logging for PowerDNS Recursor. Only active when
-- /etc/powerdns/querylog.enabled contains "1" (written by the web UI).
-- Toggling reloads this script via `rec_control reload-lua-script`.

local logfile = nil

local flag = io.open("/etc/powerdns/querylog.enabled", "r")
if flag then
    local content = flag:read("*l")
    flag:close()
    if content == "1" then
        logfile = io.open("/var/log/pdns/querylog.log", "a")
    end
end

local qtypeNames = {
    [1] = "A", [2] = "NS", [5] = "CNAME", [6] = "SOA", [12] = "PTR",
    [15] = "MX", [16] = "TXT", [28] = "AAAA", [33] = "SRV", [65] = "HTTPS",
    [255] = "ANY",
}

function preresolve(dq)
    if logfile then
        local qtype = qtypeNames[dq.qtype] or tostring(dq.qtype)
        logfile:write(string.format("%d\t%s\t%s\t%s\n", os.time(), dq.remoteaddr:toString(), dq.qname:toString(), qtype))
        logfile:flush()
    end
    return false
end
